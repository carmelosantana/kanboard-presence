<?php
require_once 'tests/units/Base.php';

use JsonRPC\Exception\AccessDeniedException;
use KanboardTests\units\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Model\GroupMemberModel;
use Kanboard\Model\GroupModel;
use Kanboard\Model\ProjectGroupRoleModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\Presence\Model\AgentDetector;
use Kanboard\Plugin\Presence\Model\McpPresence;
use Kanboard\Plugin\Presence\Model\PresenceSettings;

class McpFakeAgentDetector extends AgentDetector
{
    public array $ids = [];
    public function agentIds(array $userIds): array { return array_values(array_intersect($userIds, $this->ids)); }
}

class McpPresenceTest extends Base
{
    private int $pid;
    private int $zoe;
    private int $amy;
    private int $bot;
    private int $gina;
    private int $outsider;
    private int $vera;
    private McpFakeAgentDetector $agents;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/../Schema/Sqlite.php';
        \Kanboard\Plugin\Presence\Schema\version_1($this->container['db']->getConnection());
        $users = new UserModel($this->container);
        $this->zoe = $users->create(['username' => 'zoe.login', 'name' => 'Zoe', 'email' => 'zoe@example.org']);
        $this->amy = $users->create(['username' => 'amy.login', 'name' => 'Amy', 'email' => 'amy@example.org']);
        $this->bot = $users->create(['username' => 'bot.login', 'name' => 'Bot']);
        $this->gina = $users->create(['username' => 'gina.login', 'name' => 'Gina']);
        $this->outsider = $users->create(['username' => 'out.login', 'name' => 'Out']);
        $this->vera = $users->create(['username' => 'vera.login', 'name' => 'Vera']);
        $this->pid = (new ProjectModel($this->container))->create(['name' => 'P']);
        $roles = new ProjectUserRoleModel($this->container);
        $roles->addUser($this->pid, $this->zoe, Role::PROJECT_MANAGER);
        $roles->addUser($this->pid, $this->amy, Role::PROJECT_MEMBER);
        $roles->addUser($this->pid, $this->bot, Role::PROJECT_MEMBER);
        $roles->addUser($this->pid, $this->vera, Role::PROJECT_VIEWER);
        $gid = (new GroupModel($this->container))->create('crew');
        (new GroupMemberModel($this->container))->addUser($gid, $this->gina);
        (new ProjectGroupRoleModel($this->container))->addGroup($this->pid, $gid, Role::PROJECT_MEMBER);
        $this->agents = new McpFakeAgentDetector($this->container);
    }

    private function loginAs(int $userId): void
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById($userId));
    }

    private function seen(int $userId, int $seenAgo, ?int $beatAgo = null): void
    {
        $this->container['db']->table('presence')->insert([
            'user_id' => $userId, 'last_seen' => time() - $seenAgo,
            'last_beat' => $beatAgo === null ? 0 : time() - $beatAgo, 'source' => 'web',
        ]);
    }

    private function members(array $args = []): array
    {
        $this->container['memoryCache']->flush();
        return (new McpPresence($this->container, $this->agents))->listMembers($args + ['project_id' => $this->pid]);
    }

    private function assertDenied(array $args = []): void
    {
        try {
            $this->members($args);
            $this->fail('Expected AccessDeniedException');
        } catch (AccessDeniedException $e) {
            $this->addToAssertionCount(1);
        }
    }

    // Catches: requiring a role instead of access, or checking direct membership only.
    public function testEveryoneWithProjectAccessMayList(): void
    {
        foreach ([$this->zoe, $this->amy, $this->vera, $this->gina, 1] as $userId) {
            $this->loginAs($userId);
            $this->assertCount(5, $this->members()['members'], "user $userId");
        }
    }

    // Catches: a missing access check.
    public function testNonMemberAndSignedOutAreDenied(): void
    {
        $this->assertDenied();
        $this->loginAs($this->outsider);
        $this->assertDenied();
    }

    // Catches: checking one project and reading another, or trusting any member of any project.
    public function testMemberOfAnotherProjectIsDenied(): void
    {
        $other = (new ProjectModel($this->container))->create(['name' => 'Other']);
        (new ProjectUserRoleModel($this->container))->addUser($other, $this->outsider, Role::PROJECT_MANAGER);
        $this->loginAs($this->outsider);
        $this->assertSame([$this->outsider], array_column($this->members(['project_id' => $other])['members'], 'user_id'));
        $this->assertDenied();
    }

    // Catches: dropping the project lookup, since isUserAllowed() answers true for an admin whatever the id.
    public function testUnknownProjectIsDeniedForUserAndAdmin(): void
    {
        foreach ([$this->zoe, 1] as $userId) {
            $this->loginAs($userId);
            $this->assertDenied(['project_id' => 999]);
        }
    }

    // Catches: passing the model row through, which carries username, email and avatar path.
    public function testReturnsOnlyTheAllowedFieldsInPageOrder(): void
    {
        $this->seen($this->zoe, 10, 10);
        $this->seen($this->gina, 600);
        $this->loginAs($this->amy);
        $result = $this->members();

        $this->assertSame(
            ['project_id', 'enabled', 'you_appear_offline', 'counts', 'members', 'agents_left_out', 'truncated'],
            array_keys($result)
        );
        $this->assertSame([$this->zoe, $this->gina, $this->amy, $this->bot, $this->vera], array_column($result['members'], 'user_id'));
        $this->assertSame(['user_id' => $this->zoe, 'name' => 'Zoe', 'state' => 'online', 'is_agent' => false, 'is_self' => false], $result['members'][0]);
        $this->assertSame(['user_id' => $this->amy, 'name' => 'Amy', 'state' => 'offline', 'is_agent' => false, 'is_self' => true], $result['members'][2]);
        $this->assertSame(['online' => 1, 'away' => 1, 'offline' => 3], $result['counts']);
        $this->assertTrue($result['enabled']);
        $this->assertFalse($result['you_appear_offline']);
        $this->assertFalse($result['truncated']);

        $json = json_encode($result);
        foreach (['.login', '@example', 'avatar', 'last_', 'source', (string) intdiv(time(), 1000)] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
    }

    // Catches: any field, count, order or limit that depends on the opt-out. The whole response is compared
    // between "Zoe hides while active" and "Zoe never signed in", as a project manager and an app admin see it.
    public function testHiddenPersonIsIndistinguishableFromOffline(): void
    {
        // Zoe and a namesake, so a tie in the name order would show too.
        $twin = (new UserModel($this->container))->create(['username' => 'twin.login', 'name' => 'zoe']);
        (new ProjectUserRoleModel($this->container))->addUser($this->pid, $twin, Role::PROJECT_MEMBER);
        $this->seen($this->amy, 5, 5);
        $this->agents->ids = [$this->bot];
        $hide = new PresenceSettings($this->container);

        foreach ([$this->amy, 1] as $viewer) {
            $this->loginAs($viewer);
            foreach ([[], ['limit' => 2], ['include_agents' => true]] as $args) {
                foreach ([$this->zoe, $twin, $this->bot] as $person) {
                    $this->container['db']->table('presence')->eq('user_id', $person)->remove();
                    $hide->setHidden($person, false);
                    $offline = json_encode($this->members($args));

                    $this->seen($person, 5, 5);
                    $visible = json_encode($this->members($args));
                    $hide->setHidden($person, true);
                    $hidden = json_encode($this->members($args));

                    if ($person !== $this->bot || isset($args['include_agents'])) {
                        $this->assertNotSame($offline, $visible, 'the fixture person must show while visible');
                    }
                    $this->assertSame($offline, $hidden);
                    $this->assertStringNotContainsString('hidden', $hidden);

                    $this->container['db']->table('presence')->eq('user_id', $person)->remove();
                    $hide->setHidden($person, false);
                }
            }
        }
    }

    // Catches: using beat()'s rule (instance switch only) instead of the strip's.
    public function testCallerWhoAppearsOfflineSeesNobody(): void
    {
        $this->seen($this->zoe, 5, 5);
        $this->loginAs($this->amy);
        (new PresenceSettings($this->container))->setHidden($this->amy, true);
        $this->assertSame([
            'project_id' => $this->pid, 'enabled' => true, 'you_appear_offline' => true,
            'counts' => ['online' => 0, 'away' => 0, 'offline' => 0], 'members' => [], 'agents_left_out' => 0, 'truncated' => false,
        ], $this->members());
    }

    // Catches: ignoring the admin switch, or answering it before the access check.
    public function testInstanceSwitchOffReturnsNobody(): void
    {
        $this->seen($this->zoe, 5, 5);
        (new PresenceSettings($this->container))->setEnabled(false);
        $this->loginAs($this->amy);
        $result = $this->members();
        $this->assertFalse($result['enabled']);
        $this->assertSame([], $result['members']);
        $this->assertSame(['online' => 0, 'away' => 0, 'offline' => 0], $result['counts']);

        $this->loginAs($this->outsider);
        $this->assertDenied();
    }

    // Catches: agents in the default answer, or left out without being counted.
    public function testAgentsAreOptIn(): void
    {
        $this->agents->ids = [$this->bot];
        $this->loginAs($this->amy);

        $default = $this->members();
        $this->assertNotContains($this->bot, array_column($default['members'], 'user_id'));
        $this->assertSame(1, $default['agents_left_out']);
        $this->assertSame(4, array_sum($default['counts']));
        $this->assertSame($default, $this->members(['include_agents' => false]));

        $all = $this->members(['include_agents' => true]);
        $this->assertSame([$this->bot], array_column(array_filter($all['members'], fn ($m) => $m['is_agent']), 'user_id'));
        $this->assertSame(0, $all['agents_left_out']);
        $this->assertSame(5, array_sum($all['counts']));
    }

    public function testWithoutAgentsPluginEveryoneIsAPerson(): void
    {
        $this->loginAs($this->amy);
        $result = (new McpPresence($this->container, new AgentDetector($this->container, 'No\\Such\\AgentTable')))->listMembers(['project_id' => $this->pid]);
        $this->assertCount(5, $result['members']);
        $this->assertSame(0, $result['agents_left_out']);
        $this->assertNotContains(true, array_column($result['members'], 'is_agent'));
    }

    public function testDisabledUsersAreNotListed(): void
    {
        (new UserModel($this->container))->disable($this->zoe);
        $this->loginAs($this->amy);
        $result = $this->members();
        $this->assertNotContains($this->zoe, array_column($result['members'], 'user_id'));
        $this->assertSame(4, array_sum($result['counts']));
    }

    // Catches: an unbounded list, a wrong default, or counts taken after the cut.
    public function testListAndNamesAreBounded(): void
    {
        $users = new UserModel($this->container);
        $roles = new ProjectUserRoleModel($this->container);
        for ($i = 0; $i < 46; $i++) {
            $roles->addUser($this->pid, $users->create(['username' => "extra$i", 'name' => "Extra $i"]), Role::PROJECT_MEMBER);
        }
        $users->update(['id' => $this->amy, 'name' => str_repeat('é', 250)]);
        $this->seen($this->amy, 5, 5);
        $this->loginAs($this->amy);

        $result = $this->members();
        $this->assertCount(50, $result['members']);
        $this->assertTrue($result['truncated']);
        $this->assertSame(51, array_sum($result['counts']));
        $this->assertSame(str_repeat('é', 200), $result['members'][0]['name']);

        $this->assertFalse($this->members(['limit' => 51])['truncated']);
        $this->assertCount(1, $this->members(['limit' => 1])['members']);
    }

    // Catches: a touch() in the handler. A read-only token may call this tool, so it must write nothing.
    public function testWritesNothing(): void
    {
        $this->seen($this->amy, 5000);
        $this->seen($this->zoe, 5, 5);
        (new PresenceSettings($this->container))->setHidden($this->zoe, true);
        $this->loginAs($this->amy);
        $dump = fn () => array_map(
            fn (string $table) => $this->container['db']->table($table)->findAll(),
            ['presence', 'user_has_metadata', 'settings', 'users']
        );
        $before = $dump();
        $this->members();
        $this->members(['include_agents' => true]);
        $this->assertSame($before, $dump());
    }
}
