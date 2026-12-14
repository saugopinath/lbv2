<?php

namespace App\Services;

use App\Contracts\DynamicFormHandlerInterface;
use App\Contracts\SchemeRestrictionServiceInterface;
use App\Helpers\SchemeCapacityHelper;
use App\Helpers\WorkFlowPermissionHelper;
use Exception;
use Illuminate\Support\Facades\Auth;

class DynamicFormService implements DynamicFormHandlerInterface
{
    private static array $entryAccessCache = [];

    public function __construct(
        private ?SchemeRestrictionServiceInterface $restrictionService = null
    ) {
    }

    public static function clearCache(): void
    {
        self::$entryAccessCache = [];
    }

    private function restrictionService(): SchemeRestrictionServiceInterface
    {
        return $this->restrictionService ??= app(SchemeRestrictionServiceInterface::class);
    }

    /**
     * Evaluate full entry access combining Spatie permissions, SchemePermissionSettings,
     * and Partially Open (including Aadhaar whitelist when supplied).
     */
    public function evaluateEntryAccess(
        int $schemeId,
        ?int $entryType = null,
        ?string $applicationId = null,
        ?string $aadhaarToken = null
    ): array {
        $user = Auth::user();
        $cacheKey = ($user?->id ?? 0) . ":{$schemeId}:" . ($entryType ?? 'any') . ':' . ($applicationId ?? '') . ':' . ($aadhaarToken ?? '');

        if (array_key_exists($cacheKey, self::$entryAccessCache)) {
            return self::$entryAccessCache[$cacheKey];
        }

        return self::$entryAccessCache[$cacheKey] = $this->computeEntryAccess(
            $schemeId,
            $entryType,
            $applicationId,
            $aadhaarToken,
            $user
        );
    }

    private function computeEntryAccess(
        int $schemeId,
        ?int $entryType,
        ?string $applicationId,
        ?string $aadhaarToken,
        $user
    ): array {
        if (!WorkFlowPermissionHelper::canEntry($schemeId) || !WorkFlowPermissionHelper::canCreateEntry($schemeId)) {
            return [
                'allowed' => false,
                'mode' => 'blocked',
                'reason' => 'unauthorized',
                'message' => 'You are not authorized to create entry or for any application type entry.',
            ];
        }

        $restrictionService = $this->restrictionService();
        $location = $restrictionService->resolveLocationContext();
        $appIdInt = !empty($applicationId) ? (int) $applicationId : null;

        // When Aadhaar token is already known before application_type is picked (e.g. DupAadhaarCheckV2),
        // evaluate against each Spatie-permitted entry type so type-specific Partially Open rules all match.
        if ($entryType === null && $aadhaarToken !== null) {
            $hasNormal = WorkFlowPermissionHelper::canNormalEntryAllow($schemeId);
            $hasDs = WorkFlowPermissionHelper::canDuareSarkarEntryAllow($schemeId);
            $lastBlocked = null;

            if ($hasNormal) {
                $normalAccess = $this->evaluateEntryAccess($schemeId, 1, $applicationId, $aadhaarToken);
                if ($normalAccess['allowed']) {
                    return $normalAccess;
                }
                $lastBlocked = $normalAccess;
            }

            if ($hasDs) {
                $dsAccess = $this->evaluateEntryAccess($schemeId, 2, $applicationId, $aadhaarToken);
                if ($dsAccess['allowed']) {
                    return $dsAccess;
                }
                $lastBlocked = $lastBlocked ?? $dsAccess;
            }

            if ($lastBlocked !== null) {
                return $lastBlocked;
            }
        }

        $baseAccess = $restrictionService->evaluateFirstBlockedOrPartial(
            ['submit-lb-form', 'create-entry', 'Entry Allow'],
            $schemeId,
            $user,
            $location,
            $appIdInt,
            $aadhaarToken,
            $entryType
        );

        if (!$baseAccess['allowed']) {
            return $baseAccess;
        }

        if ($entryType !== null && in_array($entryType, [1, 2], true)) {
            $typePerms = $entryType === 1
                ? ['Normal Entry Allow', 'Normal Entry']
                : ['Duare Sarkar Entry Allow', 'Duare Sarkar Entry'];

            $typeAccess = $restrictionService->evaluateFirstBlockedOrPartial(
                $typePerms,
                $schemeId,
                $user,
                $location,
                $appIdInt,
                $aadhaarToken,
                $entryType
            );

            if (!$typeAccess['allowed']) {
                return $typeAccess;
            }

            return ($typeAccess['mode'] ?? 'normal') === 'partially_open' ? $typeAccess : $baseAccess;
        }

        // Initial page open: ensure at least one Spatie-permitted entry type is allowed by restrictions
        $hasNormal = WorkFlowPermissionHelper::canNormalEntryAllow($schemeId);
        $hasDs = WorkFlowPermissionHelper::canDuareSarkarEntryAllow($schemeId);

        $anyTypeAllowed = false;
        $lastBlocked = null;

        if ($hasNormal) {
            $normalAccess = $restrictionService->evaluateFirstBlockedOrPartial(
                ['Normal Entry Allow', 'Normal Entry'],
                $schemeId,
                $user,
                $location,
                $appIdInt,
                $aadhaarToken,
                1
            );
            if ($normalAccess['allowed']) {
                $anyTypeAllowed = true;
            } else {
                $lastBlocked = $normalAccess;
            }
        }

        if ($hasDs) {
            $dsAccess = $restrictionService->evaluateFirstBlockedOrPartial(
                ['Duare Sarkar Entry Allow', 'Duare Sarkar Entry'],
                $schemeId,
                $user,
                $location,
                $appIdInt,
                $aadhaarToken,
                2
            );
            if ($dsAccess['allowed']) {
                $anyTypeAllowed = true;
            } else {
                $lastBlocked = $lastBlocked ?? $dsAccess;
            }
        }

        if (!$anyTypeAllowed && $lastBlocked !== null) {
            return $lastBlocked;
        }

        return $baseAccess;
    }

    // Check if the user is authorized to create/submit entries for the scheme.
    public function authorizeEntry(int $schemeId): bool
    {
        return $this->evaluateEntryAccess($schemeId)['allowed'];
    }

    // Retrieve application type options filtered by user permissions, restrictions, and doorcamp config.
    public function getPermittedApplicationTypes(int $schemeId, array $rawOptions = []): array
    {
        $options = $rawOptions;

        $doorcampFull = config('applications.doorcamp.doorcamp_full', env('DOORCAMP_FULL', 'Duare Sarkar'));

        if (!WorkFlowPermissionHelper::canNormalEntryAllow($schemeId) || !$this->evaluateEntryAccess($schemeId, 1)['allowed']) {
            unset($options[1]);
        }

        if (!WorkFlowPermissionHelper::canDuareSarkarEntryAllow($schemeId) || !$this->evaluateEntryAccess($schemeId, 2)['allowed']) {
            unset($options[2]);
        } else {
            if (isset($options[2])) {
                $options[2] = $doorcampFull;
            }
        }

        return $options;
    }

    // Check capacity availability and restriction access for the given scheme and application types.
    public function isCapacityAvailable(
        int $schemeId,
        int $actionType,
        array $applicationTypes,
        bool $isEdit = false,
        ?string $applicationId = null,
        ?string $aadhaarToken = null
    ): array {
        $entryType = !empty($applicationTypes) ? (int) $applicationTypes[0] : null;
        $access = $this->evaluateEntryAccess($schemeId, $entryType, $applicationId, $aadhaarToken);

        if (!$access['allowed']) {
            return [
                'is_processed' => false,
                'reason' => $access['reason'] ?? 'restricted',
                'message' => $access['message'] ?? 'This action is currently restricted for the selected scheme/location.',
                'remaining_capacity' => 0,
                'model' => 'Scheme',
            ];
        }

        if ($isEdit || !empty($applicationId)) {
            return [
                'is_processed' => true,
                'remaining_capacity' => $access['remaining'] ?? null,
                'model' => 'Scheme',
            ];
        }

        // In partially_open mode, checkPartiallyOpen() inside evaluateAccess() already enforced its own limit
        if (($access['mode'] ?? 'normal') === 'partially_open') {
            return [
                'is_processed' => true,
                'remaining_capacity' => $access['remaining'] ?? null,
                'model' => 'Scheme',
            ];
        }

        $location = $this->restrictionService()->resolveLocationContext();

        return SchemeCapacityHelper::checkQuota(
            $schemeId,
            $actionType,
            $applicationTypes,
            Auth::id(),
            $location,
            1
        );
    }

    // Perform pre-submission checks (permissions, restrictions & capacity) before saving.
    public function processSubmission(
        array $formData,
        int $schemeId,
        int $actionType,
        bool $isEdit,
        ?string $applicationId,
        ?string $aadhaarToken = null
    ): bool {
        $type = $formData['application_type'] ?? null;

        if (empty($type)) {
            throw new Exception('Application type is required or not authorized.');
        }

        if ($type == 1 && !WorkFlowPermissionHelper::canNormalEntryAllow($schemeId)) {
            throw new Exception('Normal entry is not allowed.');
        }

        if ($type == 2 && !WorkFlowPermissionHelper::canDuareSarkarEntryAllow($schemeId)) {
            $doorcampFull = config('applications.doorcamp.doorcamp_full', env('DOORCAMP_FULL', 'Duare Sarkar'));
            throw new Exception("{$doorcampFull} entry is not allowed.");
        }

        $effectiveToken = $aadhaarToken ?? ($formData['aadhaar_token'] ?? null);

        $capacityResult = $this->isCapacityAvailable(
            $schemeId,
            $actionType,
            [(int) $type],
            $isEdit,
            $applicationId,
            $effectiveToken
        );

        if (!$capacityResult['is_processed']) {
            $msg = $capacityResult['message'] ?? SchemeCapacityHelper::formatExceededMessage($capacityResult);
            throw new Exception($msg);
        }

        return true;
    }
}
