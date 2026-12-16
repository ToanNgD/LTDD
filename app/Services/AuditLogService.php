<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditLogService
{
    public function log(
        string $entityType,
        ?int $entityId,
        string $action,
        ?int $actorId = null,
        ?string $note = null,
        ?array $beforeData = null,
        ?array $afterData = null
    ): AuditLog {
        return AuditLog::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'actor_id' => $actorId,
            'note' => $note,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'created_at' => now(),
        ]);
    }
}
