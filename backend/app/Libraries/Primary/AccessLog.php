<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Models\Primary\PrimaryAccessLogModel;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * Records that an adult viewed or changed a child's data (who, which child, what, when).
 */
final class AccessLog
{
    /**
     * Appends one access record.
     *
     * @param int      $actorId   Shield user id of the adult
     * @param string   $role      parent | teacher | admin
     * @param int|null $learnerId Child concerned, if any
     * @param string   $action    Short action name, e.g. "activity.view"
     */
    public static function record(int $actorId, string $role, ?int $learnerId, string $action): void
    {
        $request = service('request');

        model(PrimaryAccessLogModel::class)->record([
            'actor_id'   => $actorId,
            'actor_role' => $role,
            'learner_id' => $learnerId,
            'action'     => $action,
            'ip_address' => $request instanceof IncomingRequest ? $request->getIPAddress() : null,
        ]);
    }
}
