<?php
namespace Kanboard\Plugin\Presence\Model;

use JsonRPC\Exception\AccessDeniedException;
use Kanboard\Core\Base;
use Kanboard\Plugin\Presence\Helper\PresenceHelper;

// The project strip's lineup for McpServer, which has already signed the caller in. Read-only tokens may
// call this, so it never records activity. Someone who appears offline is returned as plain "offline":
// no field, count or note may tell them apart from someone who is away from Kanboard.
class McpPresence extends Base
{
    const DEFAULT_LIMIT = 50;
    const MAX_LIMIT = 200;
    const MAX_NAME = 200;

    private ?AgentDetector $agents;

    public function __construct($container, ?AgentDetector $agents = null)
    {
        parent::__construct($container);
        $this->agents = $agents;
    }

    public function listMembers(array $args): array
    {
        $projectId = (int) $args['project_id'];
        $userId = (int) $this->userSession->getId();
        // isUserAllowed() answers true to an admin for any id, so the project is looked up first.
        if ($userId < 1 || empty($this->projectModel->getById($projectId))
            || ! $this->projectPermissionModel->isUserAllowed($projectId, $userId)) {
            throw new AccessDeniedException();
        }

        $helper = new PresenceHelper($this->container);
        $lineup = $helper->active() ? (new PresenceModel($this->container))->lineup($projectId, $userId, null, $this->agents) : [];
        $shown = ($args['include_agents'] ?? false) === true
            ? $lineup
            : array_values(array_filter($lineup, fn ($m) => ! $m['is_bot']));
        $limit = max(1, min(self::MAX_LIMIT, (int) ($args['limit'] ?? self::DEFAULT_LIMIT)));

        $counts = ['online' => 0, 'away' => 0, 'offline' => 0];
        foreach ($shown as $m) {
            $counts[$m['state']]++;
        }

        return [
            'project_id' => $projectId,
            'enabled' => $helper->enabled(),
            'you_appear_offline' => $helper->hidden(),
            'counts' => $counts,
            'members' => array_map(fn ($m) => [
                'user_id' => $m['user_id'],
                'name' => mb_substr((string) $m['name'], 0, self::MAX_NAME),
                'state' => $m['state'],
                'is_agent' => $m['is_bot'],
                'is_self' => $m['is_self'],
            ], array_slice($shown, 0, $limit)),
            'agents_left_out' => count($lineup) - count($shown),
            'truncated' => count($shown) > $limit,
        ];
    }
}
