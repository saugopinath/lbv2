<?php

namespace App\Contracts;

interface WorkflowServiceInterface
{
    public function getLevelRoles($schemeId, $rank = null, $schemeModuleId = null, $moduleCode = null);

    public function getWorkflowStepTargets($schemeId, $schemeModuleId = null): array;

    public function getAllLevelRoleRanks($schemeId, $schemeModuleId = null): array;

    public function authorizeWorkflowAction(
        int $schemeId,
        int|string $action,
        ?int $entryType = null,
        ?int $applicationId = null,
        bool $isBulk = false,
        int $incomingCount = 1
    ): array;

    public function authorizeWorkflowActions(
        int $schemeId,
        int|string $action,
        array $items,
        bool $isBulk = true
    ): array;
}
