<?php

namespace App\Contracts;

interface WorkflowServiceInterface
{
    public function getLevelRoles($schemeId, $rank = null, $schemeModuleId = null, $moduleCode = null);

    public function getWorkflowStepTargets($schemeId, $schemeModuleId = null): array;

    public function getAllLevelRoleRanks($schemeId, $schemeModuleId = null): array;
}
