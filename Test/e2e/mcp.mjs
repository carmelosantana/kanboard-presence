// Live check of the presence_members tool over real MCP, against a throwaway Kanboard with McpServer 0.7.0 or later. It creates users and tokens there.
// KB_CONTAINER=<container> KB_PORT=<loopback port> node Test/e2e/mcp.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';

const container = process.env.KB_CONTAINER;
const origin = 'http://127.0.0.1:' + Number(process.env.KB_PORT);
const php = (code, ...args) => execFileSync('docker', ['exec', '-i', '-u', 'nginx', container, 'php', '--', ...args],
    {input: "<?php require '/var/www/app/app/common.php';\n" + code, encoding: 'utf8'});
const tokens = {};
let id = 0;

async function rpc(path, who, method, params = {}) {
    const response = await fetch(origin + path, {
        method: 'POST', redirect: 'manual',
        headers: {Authorization: 'Bearer ' + tokens[who], 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream'},
        body: JSON.stringify({jsonrpc: '2.0', id: ++id, method, params}),
    });
    return {status: response.status, ...(response.status === 200 ? await response.json() : {})};
}
async function call(who, name, args, path = '/mcp') {
    const reply = await rpc(path, who, 'tools/call', {name, arguments: args});
    assert.ok(reply.result && !reply.result.isError, `${who} ${name}: ${JSON.stringify(reply)}`);
    return JSON.parse(reply.result.content[0].text);
}
async function refused(who, name, args, pattern, path = '/mcp') {
    const reply = await rpc(path, who, 'tools/call', {name, arguments: args});
    const text = reply.error?.message ?? (reply.result?.isError ? reply.result.content[0].text : '');
    assert.match(text, pattern, `${who} ${name} was not refused: ${JSON.stringify(reply)}`);
}
/** A signed-in browser session, with the cookies Kanboard sets. */
async function signIn(username, password) {
    const jar = new Map();
    const go = async (url, options = {}) => {
        const response = await fetch(new URL(url, origin), {redirect: 'manual', ...options, headers: {Cookie: [...jar].map(c => c.join('=')).join('; '), ...options.headers}});
        for (const cookie of response.headers.getSetCookie()) {
            const [, name, value] = /^([^=]+)=([^;]*)/.exec(cookie);
            jar.set(name, value);
        }
        return response;
    };
    const form = await (await go('/?controller=AuthController&action=login')).text();
    const csrf_token = /name="csrf_token" value="([^"]+)"/.exec(form)[1];
    const reply = await go('/?controller=AuthController&action=check', {method: 'POST', body: new URLSearchParams({csrf_token, username, password})});
    assert.equal(reply.status, 302, 'sign in as ' + username);
    assert.equal((await go('/?controller=DashboardController&action=show')).status, 200, username + ' is signed in');
    return go;
}

const seeded = JSON.parse(php(`
    use Kanboard\\Core\\Security\\Role;
    $tokens = new Kanboard\\Plugin\\McpServer\\Auth\\TokenStore($container['db']);
    $ids = $issued = [];
    foreach (['viewer', 'person', 'never', 'outsider'] as $name) {
        $username = 'presence.' . $name;
        $ids[$name] = $container['userModel']->create(['username' => $username, 'password' => 'fixture-' . $name, 'name' => 'Same Name', 'email' => $name . '@private.test']);
        foreach (['write', 'read'] as $scope) {
            $issued[$name . ($scope === 'read' ? 'Read' : '')] = $username . ':' . $tokens->issue($ids[$name], $scope, $scope, null)['token'];
        }
    }
    $project = $container['projectModel']->create(['name' => 'Presence check']);
    foreach (['viewer' => Role::PROJECT_VIEWER, 'person' => Role::PROJECT_MEMBER, 'never' => Role::PROJECT_MEMBER] as $name => $role) {
        $container['projectUserRoleModel']->addUser($project, $ids[$name], $role);
    }
    echo json_encode(['ids' => $ids, 'project' => $project, 'tokens' => $issued]);
`));
Object.assign(tokens, seeded.tokens);
const {ids, project} = seeded;
const list = (who, args = {}) => call(who, 'presence_members', {action: 'list', project_id: project, ...args});
const rows = () => php(`echo json_encode($container['db']->table('presence')->asc('user_id')->findAll());`);

// 1. Listed for a read-only token, on both endpoints it belongs to.
for (const who of ['viewer', 'viewerRead']) {
    const tool = (await rpc('/mcp', who, 'tools/list')).result.tools.find(t => t.name === 'presence_members');
    assert.ok(tool, who);
    assert.equal(tool.annotations.readOnlyHint, true);
    assert.equal(tool.annotations.title ?? tool.title, 'Presence of project members');
    assert.ok(Buffer.byteLength(JSON.stringify(tool.inputSchema)) < 5000);
}
console.log('PASS tools/list: presence_members with a write and a read-only token');

// 2. Nobody active yet.
const quiet = await list('viewer');
assert.deepEqual(quiet.counts, {online: 0, away: 0, offline: 3});
assert.equal(quiet.members.length, 3);
const asOffline = JSON.stringify(quiet);

// 3. A person signs in on the web and their open tab sends a heartbeat.
const person = await signIn('presence.person', 'fixture-person');
const page = await (await person(`/?controller=BoardViewController&action=show&project_id=${project}`)).text();
const csrf = /data-csrf="([^"]+)"/.exec(page)[1];
const body = new FormData();
body.append('csrf_token', csrf);
const beat = await person(`/?controller=HeartbeatController&action=beat&plugin=Presence&project_id=${project}`, {method: 'POST', body});
assert.equal(beat.status, 200);
assert.equal((await beat.json()).enabled, true);
const active = await list('viewer');
assert.deepEqual(active.counts, {online: 1, away: 0, offline: 2});
assert.deepEqual(active.members[0], {user_id: ids.person, name: 'Same Name', state: 'online', is_agent: false, is_self: false});
console.log('PASS list: a web heartbeat shows the person online');

// 4. They appear offline, with the fresh row still there: byte for byte the answer from before they signed in.
const toggle = /href="([^"]*PresenceSettingsController[^"]*toggle[^"]*)"|href="([^"]*presence\/toggle[^"]*)"/.exec(page);
assert.equal((await person((toggle[1] ?? toggle[2]).replaceAll('&amp;', '&'))).status, 302);
assert.ok(JSON.parse(rows()).some(row => Number(row.user_id) === ids.person && Number(row.last_beat) > 0));
assert.equal(JSON.stringify(await list('viewer')), asOffline);
assert.equal(JSON.stringify(await list('viewerRead')), asOffline);
const own = await list('person');
assert.deepEqual([own.you_appear_offline, own.members.length, own.counts.offline], [true, 0, 0]);
assert.ok(!/private\.test|presence\.|last_|avatar/.test(asOffline + JSON.stringify(active)));
console.log('PASS list: appearing offline is byte for byte the same as never having signed in');

// 5. Denied, refused arguments and no writes.
await refused('outsider', 'presence_members', {action: 'list', project_id: project}, /access denied/i);
await refused('outsiderRead', 'presence_members', {action: 'list', project_id: project}, /access denied/i);
await refused('viewer', 'presence_members', {action: 'list', project_id: 999999}, /access denied/i);
await refused('viewer', 'presence_members', {action: 'list', project_id: project, limit: 201}, /limit/);
const before = rows();
await list('viewerRead', {include_agents: true, limit: 1});
assert.equal(rows(), before);
assert.ok(!JSON.parse(before).some(row => Number(row.user_id) === ids.viewer), 'the caller was never recorded');
console.log('PASS denied for a non-member and an unknown project; no presence row changed');
