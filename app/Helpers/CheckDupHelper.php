<?php

namespace App\Helpers;

use App\Contracts\AadhaarEncryptionServiceInterface;
use App\Models\ApplicantIncompleteDetail;
use App\Models\BeneficiaryAadhaar;
use App\Models\BeneficiaryBankDetail;
use App\Models\BeneficiaryPersonalDetail;

class CheckDupHelper
{
    public static function checkDuplicate(string $type, string $value, $incompleteType, $schemeId, ?int $excludeApplicationId = null)
    {
        if (empty($value)) {
            return true;
        }

        if ($type === 'aadhaar') {
            $encryptedAadhaar = app(AadhaarEncryptionServiceInterface::class)->generateEncryptedAadhaar($value);

            $existsInCommonList = BeneficiaryAadhaar::where('aadhaar_token', $encryptedAadhaar)
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereRelation('personal', 'scheme_id', $schemeId)
                ->whereRelation('personal', 'is_final', 1)
                ->whereRelation('personal', 'next_level_role_id', '!=', -100)
                ->exists();

            $existsInIncomplete = ApplicantIncompleteDetail::where('scheme_id', $schemeId)
                ->whereIn('is_active', [0, 1])
                ->whereIn('incomplete_type', ['141', '149', '1414'])
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereJsonContains('new_value->aadhaar_no', $value)
                ->exists();

            if ($existsInCommonList || $existsInIncomplete) {
                return "Duplicate found for Aadhaar: {$value}";
            }

            return true;
        }

        if ($type === 'mobile') {
            $existsInCommonList = BeneficiaryPersonalDetail::where('other_details->mobile_no', $value)
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->where('scheme_id', $schemeId)
                ->where('is_final', 1)
                ->where('next_level_role_id', '!=', -100)
                ->exists();

            $existsInIncomplete = ApplicantIncompleteDetail::where('scheme_id', $schemeId)
                ->whereIn('is_active', [0, 1])
                ->whereIn('incomplete_type', ['142', '1410'])
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereJsonContains('new_value->mobile_no', $value)
                ->exists();

            if ($existsInCommonList || $existsInIncomplete) {
                return "Duplicate found for Mobile: {$value}";
            }

            return true;
        }

        if ($type === 'bank') {
            $existsInCommonList = BeneficiaryBankDetail::where('bankaccountnumber', $value)
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereRelation('personal', 'scheme_id', $schemeId)
                ->whereRelation('personal', 'is_final', 1)
                ->whereRelation('personal', 'next_level_role_id', '!=', -100)
                ->exists();

            $existsInIncomplete = ApplicantIncompleteDetail::where('scheme_id', $schemeId)
                ->whereIn('is_active', [0, 1])
                ->whereIn('incomplete_type', ['145', '146', '1411', '1412', '1413'])
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereJsonContains('new_value->bank_account_number', $value)
                ->exists();

            if ($existsInCommonList || $existsInIncomplete) {
                return "Duplicate found for Bank Account: {$value}";
            }

            return true;
        }

        return "Invalid check type!";
    }

    public static function checkBankMobileDuplicate(string $type, string $value, $schemeId, ?int $excludeApplicationId = null)
    {
        $errors = [];

        if ($type === 'mobile') {
            $existsMobile = BeneficiaryPersonalDetail::where('other_details->mobile_no', $value)
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->where('scheme_id', $schemeId)
                ->where('is_final', 1)
                ->where('next_level_role_id', '!=', -100)
                ->exists();

            if ($existsMobile) {
                $errors[] = "Duplicate found for Mobile: {$value}";
            }
        }

        if ($type === 'bank') {
            $existsBank = BeneficiaryBankDetail::where('bankaccountnumber', $value)
                ->when($excludeApplicationId, fn($q) => $q->where('application_id', '!=', $excludeApplicationId))
                ->whereHas('personal', function ($q) use ($schemeId) {
                    $q->where('scheme_id', $schemeId)
                        ->where('is_final', 1)
                        ->where('next_level_role_id', '!=', -100);
                })
                ->exists();

            if ($existsBank) {
                $errors[] = "Duplicate found for Bank Account: {$value}";
            }
        }

        return !empty($errors) ? implode(' | ', $errors) : true;
    }
}
