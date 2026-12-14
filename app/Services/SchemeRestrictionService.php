<?php

namespace App\Services;

use App\Contracts\SchemeRestrictionServiceInterface;
use App\Helpers\DutyWorkFlowPermissionHelper;
use App\Helpers\SchemeCapacityHelper;
use App\Models\OfficeMaster;
use App\Models\Permission;
use App\Models\SchemeCapacity;
use App\Models\SchemePermissionSetting;
use App\Models\User;

class SchemeRestrictionService implements SchemeRestrictionServiceInterface
{
    /**
     * In-memory per-request caches.
     */
    private static array $ruleCache = [];
    private static array $permissionCache = [];

    public static function clearCache(): void
    {
        self::$ruleCache = [];
        self::$permissionCache = [];
    }

    /**
     * Resolves the effective LGD location array strictly from the user's active duty office.
     */
    public function resolveLocationContext(?int $applicationId = null): array
    {
        $location = [];

        $duty = DutyWorkFlowPermissionHelper::getCurrentDuty();
        $source = null;

        if (array_key_exists('district_id', $duty)) {
            $source = (object) $duty;
        } elseif (!empty($duty['office_id'])) {
            $source = OfficeMaster::select([
                'id',
                'district_id',
                'subdivision_id',
                'block_id',
                'municipalitiy_id',
                'panchayat_id',
                'ward_id',
            ])->find((int) $duty['office_id']);
        }

        if ($source) {
            if (!empty($source->district_id)) {
                $location['district_id'] = (int) $source->district_id;
            }
            if (!empty($source->subdivision_id)) {
                $location['subdivision_id'] = (int) $source->subdivision_id;
            }
            if (!empty($source->block_id)) {
                $location['rural_urban'] = 2;
                $location['block_id'] = (int) $source->block_id;
                if (!empty($source->panchayat_id)) {
                    $location['gp_id'] = (int) $source->panchayat_id;
                }
            } elseif (!empty($source->municipalitiy_id)) {
                $location['rural_urban'] = 1;
                $location['municipality_id'] = (int) $source->municipalitiy_id;
                if (!empty($source->ward_id)) {
                    $location['ward_id'] = (int) $source->ward_id;
                }
            }
        }

        return $location;
    }

    /**
     * Determines if the given permission is allowed for the scheme, user, and location.
     * Evaluates matching active rules by specificity (User > GP/Ward > Block/Muni > Subdivision > District > Scheme-wide).
     */
    public function isAllowed(string|int $permission, int $schemeId, ?User $user = null, array $location = []): bool
    {
        $resolved = $this->resolvePermission($permission);
        if (!$resolved) {
            return true;
        }

        $rules = $this->getActiveRules($schemeId, $resolved['id']);
        if ($rules->isEmpty()) {
            return true;
        }

        $userId = $user?->id;
        $bestScore = -1;
        $bestRule = null;

        foreach ($rules as $rule) {
            if (!$this->matchesContext($rule, $userId, $location)) {
                continue;
            }

            $score = $this->calculateSpecificityScore($rule);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRule = $rule;
            }
        }

        if (!$bestRule) {
            return true;
        }

        return (int) $bestRule->is_restricted === 0;
    }

    /**
     * Unified access evaluator combining scheme_permission_settings with Partially Open overrides.
     * Returns ['allowed' => bool, 'mode' => 'normal'|'partially_open'|'blocked', ...].
     */
    public function evaluateAccess(
        string|int $permission,
        int $schemeId,
        ?User $user = null,
        array $location = [],
        ?int $applicationId = null,
        ?string $aadhaarToken = null,
        ?int $entryType = null
    ): array {
        $resolved = $this->resolvePermission($permission);
        if ($this->isAllowed($permission, $schemeId, $user, $location)) {
            return [
                'allowed' => true,
                'mode' => 'normal',
            ];
        }

        $permName = $resolved['name'] ?? null;
        $actionType = $permName ? $this->resolveActionTypeForPermissionName($permName) : null;
        if ($actionType === null) {
            return [
                'allowed' => false,
                'mode' => 'blocked',
                'message' => 'This action is currently restricted for the selected scheme/location.',
            ];
        }

        $effectiveEntryType = $entryType ?? $this->inferEntryTypeForPermissionName($permName);

        $partial = SchemeCapacityHelper::checkPartiallyOpen(
            $schemeId,
            $actionType,
            $location,
            $applicationId,
            $aadhaarToken,
            $effectiveEntryType
        );

        if ($partial['allowed']) {
            return [
                'allowed' => true,
                'mode' => 'partially_open',
                'remaining' => $partial['remaining'] ?? 0,
                'total_capacity' => $partial['total_capacity'] ?? 0,
                'rule' => $partial['rule'] ?? null,
            ];
        }

        $reason = $partial['reason'] ?? 'blocked';
        $message = match ($reason) {
            'quota_exhausted' => 'Partially Open quota for this scheme/location has been exhausted.',
            'aadhaar_not_whitelisted' => 'This scheme is Partially Open, and the Aadhaar number is not in the allowed list.',
            'beneficiary_not_whitelisted' => 'This scheme is Partially Open, and the Beneficiary ID is not in the allowed list.',
            'applicant_not_whitelisted' => 'This scheme is Partially Open, and neither the Aadhaar number nor the Beneficiary ID is in the allowed list.',
            default => 'This action is currently restricted for the selected scheme/location.',
        };

        return [
            'allowed' => false,
            'mode' => 'blocked',
            'reason' => $reason,
            'message' => $message,
        ];
    }

    /**
     * Evaluate a list of permission aliases/candidates in priority order.
     * Stops and returns on the first blocked or partially_open result.
     */
    public function evaluateFirstBlockedOrPartial(
        array $permissions,
        int $schemeId,
        ?User $user = null,
        array $location = [],
        ?int $applicationId = null,
        ?string $aadhaarToken = null,
        ?int $entryType = null
    ): array {
        $partialResult = null;

        foreach ($permissions as $permission) {
            $result = $this->evaluateAccess(
                $permission,
                $schemeId,
                $user,
                $location,
                $applicationId,
                $aadhaarToken,
                $entryType
            );

            if (!$result['allowed']) {
                return $result;
            }

            if (($result['mode'] ?? 'normal') === 'partially_open' && $partialResult === null) {
                $partialResult = $result;
            }
        }

        return $partialResult ?? ['allowed' => true, 'mode' => 'normal'];
    }

    /**
     * Authorize a Beneficiary Marking request (restriction + Partially Open + standard Marking quota).
     */
    public function authorizeMarkingRequest(
        int $schemeId,
        ?int $applicationId = null,
        bool $checkQuota = true,
        ?User $user = null,
        string $permission = 'request-update-beneficiary'
    ): array {
        $location = $this->resolveLocationContext();
        $user = $user ?? auth()->user();

        $access = $this->evaluateAccess(
            $permission,
            $schemeId,
            $user,
            $location,
            $applicationId
        );

        if (!$access['allowed']) {
            return $access;
        }

        if ($checkQuota && ($access['mode'] ?? 'normal') === 'normal') {
            $quota = SchemeCapacityHelper::checkQuota(
                $schemeId,
                SchemeCapacity::ACTION_MARKING,
                [],
                $user?->id,
                $location,
                1
            );

            if (!$quota['is_processed']) {
                return [
                    'allowed' => false,
                    'mode' => 'blocked',
                    'reason' => 'quota_exceeded',
                    'message' => SchemeCapacityHelper::formatExceededMessage($quota),
                ];
            }
        }

        return $access;
    }

    private function resolvePermission(string|int $permission): ?array
    {
        $cacheKey = is_int($permission) || ctype_digit((string) $permission)
            ? 'id:' . (int) $permission
            : 'name:' . (string) $permission;

        if (!array_key_exists($cacheKey, self::$permissionCache)) {
            $row = is_int($permission) || ctype_digit((string) $permission)
                ? Permission::select(['id', 'name'])->find((int) $permission)
                : Permission::select(['id', 'name'])->where('name', (string) $permission)->first();

            self::$permissionCache[$cacheKey] = $row ? ['id' => (int) $row->id, 'name' => (string) $row->name] : null;
        }

        return self::$permissionCache[$cacheKey];
    }

    private function resolveActionTypeForPermissionName(string $name): ?int
    {
        return match (strtolower(trim($name))) {
            'submit-lb-form',
            'create-entry',
            'entry allow',
            'normal entry',
            'duare sarkar entry',
            'normal entry allow',
            'duare sarkar entry allow' => SchemeCapacity::ACTION_ENTRY,

            'verification allow',
            'normal entry verification allow',
            'duare sarkar entry verification allow',
            'bulk actions normal entry verification allow',
            'bulk actions duare sarkar entry verification allow' => SchemeCapacity::ACTION_VERIFICATION,

            'approver allow',
            'normal entry approver allow',
            'duare sarkar entry approver allow',
            'bulk actions normal entry approver allow',
            'bulk actions duare sarkar entry approver allow' => SchemeCapacity::ACTION_APPROVAL,

            'update-mark-beneficiary-details',
            'update-beneficiary-list',
            'request-update-beneficiary' => SchemeCapacity::ACTION_MARKING,

            default => null,
        };
    }

    private function inferEntryTypeForPermissionName(string $name): ?int
    {
        $lower = strtolower(trim($name));
        if (str_contains($lower, 'normal entry')) {
            return 1;
        }
        if (str_contains($lower, 'duare sarkar')) {
            return 2;
        }

        return null;
    }

    private function getActiveRules(int $schemeId, int $permissionId)
    {
        $cacheKey = "{$schemeId}:{$permissionId}";

        if (!isset(self::$ruleCache[$cacheKey])) {
            self::$ruleCache[$cacheKey] = SchemePermissionSetting::active()
                ->withinDateWindow()
                ->select([
                    'id', 'scheme_id', 'permission_id', 'is_restricted', 'user_id',
                    'district_id', 'subdivision_id', 'rural_urban', 'block_id',
                    'municipality_id', 'gp_id', 'ward_id',
                ])
                ->where('scheme_id', $schemeId)
                ->where('permission_id', $permissionId)
                ->get();
        }

        return self::$ruleCache[$cacheKey];
    }

    private function matchesContext(SchemePermissionSetting $rule, ?int $userId, array $location): bool
    {
        if (!is_null($rule->user_id) && (int) $rule->user_id !== (int) $userId) {
            return false;
        }

        $scopeKeys = ['district_id', 'subdivision_id', 'rural_urban', 'block_id', 'municipality_id', 'gp_id', 'ward_id'];

        foreach ($scopeKeys as $key) {
            if (!is_null($rule->{$key})) {
                $contextVal = $location[$key] ?? null;
                if ($contextVal === null || (int) $rule->{$key} !== (int) $contextVal) {
                    return false;
                }
            }
        }

        return true;
    }

    private function calculateSpecificityScore(SchemePermissionSetting $rule): int
    {
        $score = 1; // Scheme-wide base

        if (!is_null($rule->user_id)) {
            $score += 100;
        }
        if (!is_null($rule->gp_id) || !is_null($rule->ward_id)) {
            $score += 50;
        }
        if (!is_null($rule->block_id) || !is_null($rule->municipality_id)) {
            $score += 40;
        }
        if (!is_null($rule->subdivision_id)) {
            $score += 30;
        }
        if (!is_null($rule->district_id)) {
            $score += 20;
        }
        if (!is_null($rule->rural_urban)) {
            $score += 5;
        }

        return $score;
    }
}
