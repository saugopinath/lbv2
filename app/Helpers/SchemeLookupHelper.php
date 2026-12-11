<?php

namespace App\Helpers;

use App\Models\Block;
use App\Models\District;
use App\Models\Municipality;
use App\Models\Panchayat;
use App\Models\Permission;
use App\Models\Scheme;
use App\Models\SchemeCapacity;
use App\Models\Subdivision;
use App\Models\Ward;

class SchemeLookupHelper
{
    private static ?array $activeSchemesCache = null;
    private static ?array $districtsCache = null;
    private static ?array $permissionsListCache = null;

    public static function clearCache(): void
    {
        self::$activeSchemesCache = null;
        self::$districtsCache = null;
        self::$permissionsListCache = null;
    }

    public static function getActiveSchemesList(): array
    {
        if (self::$activeSchemesCache === null) {
            self::$activeSchemesCache = Scheme::select(['id', 'name'])
                ->where('is_active', 1)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        }

        return self::$activeSchemesCache;
    }

    public static function getDistrictsList(): array
    {
        if (self::$districtsCache === null) {
            self::$districtsCache = District::select(['id', 'name'])
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        }

        return self::$districtsCache;
    }

    public static function getPermissionsList(): array
    {
        if (self::$permissionsListCache === null) {
            self::$permissionsListCache = Permission::select(['id', 'name'])
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        }

        return self::$permissionsListCache;
    }

    public static function getSubdivisionsByDistrict(int $districtId): array
    {
        return Subdivision::select(['id', 'name'])
            ->where('district_id', $districtId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public static function getBlocksByDistrict(int $districtId): array
    {
        return Block::select(['id', 'name'])
            ->where('district_id', $districtId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public static function getMunicipalitiesByDistrict(int $districtId): array
    {
        $subIds = Subdivision::where('district_id', $districtId)->pluck('id');
        if ($subIds->isEmpty()) {
            return [];
        }

        return Municipality::select(['id', 'name'])
            ->whereIn('subdivision_id', $subIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public static function getPanchayatsByBlock(int $blockId): array
    {
        if ($blockId <= 0 || $blockId > 32767) {
            return [];
        }

        return Panchayat::select(['id', 'name'])
            ->where('block_id', $blockId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public static function getWardsByMunicipality(int $municipalityId): array
    {
        if ($municipalityId <= 0) {
            return [];
        }

        return Ward::select(['id', 'name'])
            ->where('municipality_id', $municipalityId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    /**
     * Centralized action-type + entry-type -> Spatie permission names mapping.
     */
    public static function getPermissionNamesForActions(array $actionTypes, int $entryType = 0): array
    {
        $actions = array_values(array_unique(array_map('intval', $actionTypes)));
        if (empty($actions)) {
            return [];
        }

        $permMap = [
            SchemeCapacity::ACTION_ENTRY => match ($entryType) {
                1 => ['Normal Entry Allow'],
                2 => ['Duare Sarkar Entry Allow'],
                default => ['submit-lb-form', 'Normal Entry Allow', 'Duare Sarkar Entry Allow'],
            },
            SchemeCapacity::ACTION_VERIFICATION => match ($entryType) {
                1 => ['Normal Entry Verification Allow', 'Bulk Actions Normal Entry Verification Allow'],
                2 => ['Duare Sarkar Entry Verification Allow', 'Bulk Actions Duare Sarkar Entry Verification Allow'],
                default => [
                    'Normal Entry Verification Allow',
                    'Duare Sarkar Entry Verification Allow',
                    'Bulk Actions Normal Entry Verification Allow',
                    'Bulk Actions Duare Sarkar Entry Verification Allow',
                    'view verifier incomplete',
                ],
            },
            SchemeCapacity::ACTION_APPROVAL => match ($entryType) {
                1 => ['Normal Entry Approver Allow', 'Bulk Actions Normal Entry Approver Allow'],
                2 => ['Duare Sarkar Entry Approver Allow', 'Bulk Actions Duare Sarkar Entry Approver Allow'],
                default => [
                    'Normal Entry Approver Allow',
                    'Duare Sarkar Entry Approver Allow',
                    'Bulk Actions Normal Entry Approver Allow',
                    'Bulk Actions Duare Sarkar Entry Approver Allow',
                    'view approver incomplete',
                ],
            },
            SchemeCapacity::ACTION_MARKING => [
                'update-mark-beneficiary-details',
                'request-update-beneficiary',
            ],
        ];

        $names = [];
        foreach ($actions as $at) {
            if (isset($permMap[$at])) {
                array_push($names, ...$permMap[$at]);
            }
        }

        return array_values(array_unique($names));
    }

    public static function resolvePermissionIdsForActions(array $actionTypes, int $entryType = 0): array
    {
        $names = self::getPermissionNamesForActions($actionTypes, $entryType);
        if (empty($names)) {
            return [];
        }

        return Permission::whereIn('name', $names)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();
    }
}
