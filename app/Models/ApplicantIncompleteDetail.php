<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class ApplicantIncompleteDetail extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    protected $table = 'applicant_incomplete_details';
    public $dupAction = null;
    protected $fillable = [
        'application_id',
        'beneficiary_id',
        'incomplete_type',
        'next_level_request_id',
        'new_value',
        'old_value',
        'request_id',
        'is_active',
        'change_type',
    ];

    protected $casts = [
        'new_value' => 'array',
        'old_value' => 'array',
    ];

    public function personaldetails()
    {
        return $this->belongsTo(BeneficiaryPersonalDetail::class, 'application_id');
    }
    public function contactdetails()
    {
        return $this->belongsTo(BeneficiaryContactDetail::class, 'application_id');
    }
    public function bankdetails()
    {
        return $this->belongsTo(BeneficiaryBankDetail::class, 'application_id');
    }

    public function incompleteType()
    {
        return $this->belongsTo(Codemaster::class, 'incomplete_type', 'code');
    }
    public function enclosers()
    {
        return $this->hasMany(BeneficiaryEnclosure::class, 'application_id', 'application_id');
    }
    public function incompleteTypeMapping()
    {
        return $this->belongsTo(IncompleteTypeModelMapping::class, 'incomplete_type', 'incomplete_type_code');
    }

    public function contact()
    {
        return $this->hasOne(BeneficiaryContactDetail::class, 'application_id','application_id');
    }
    public function documents()
    {
        return $this->hasMany(BeneficiaryEnclosure::class, 'application_id');
    }
    public function aadhaar()
    {
        return $this->hasOne(BeneficiaryAadhaar::class, 'application_id');
    }
    public function bank()
    {
        return $this->hasOne(BeneficiaryBankDetail::class, 'application_id', 'application_id');
    }
      public function failedPaymentDetails()
    {
        return $this->hasOne(FailedPaymentDetails::class, 'ben_id', 'beneficiary_id');
    }
     public function benPaymentDetails()
    {
        return $this->hasOne(BenPaymentDetails::class, 'ben_id', 'beneficiary_id');
    }

    public function allIssues()
    {
        return $this->hasMany(ApplicantIncompleteDetail::class, 'application_id', 'application_id')
            ->whereIn('is_active', [0, 1]);
    }

    public function scopeApplicationWise($query, $schemeId = null)
    {
        if ($schemeId) {
            $query->where('scheme_id', $schemeId);
        }

        return $query
            ->selectRaw('MIN(id) as id, application_id')
            ->groupBy('application_id')
            ->with([
                'personaldetails:application_id,beneficiary_id,scheme_id,beneficiary_name,ben_father_name,created_by_dist_code,created_by_local_body_code',
                'contactdetails:application_id,mobile_no,district_id,blockurban,gpward',
                'allIssues' => fn ($q) => $q->select(['id', 'application_id', 'incomplete_type', 'is_active'])->with('incompleteType:id,code,name'),
            ])
            ->orderBy('application_id', 'asc');
    }

    public function getIncompleteTypesNamesAttribute()
    {
        $issues = $this->relationLoaded('allIssues')
            ? $this->allIssues
            : ApplicantIncompleteDetail::where('application_id', $this->application_id)
                ->whereIn('is_active', [0, 1])
                ->with('incompleteType:id,code,name')
                ->select(['id', 'application_id', 'incomplete_type', 'is_active'])
                ->get();

        return $issues
            ->pluck('incompleteType.name')
            ->filter()
            ->values()
            ->map(function ($name, $index) {
                return ($index + 1) . '. ' . $name;
            })
            ->implode('<br>');
    }
    public function acceptRejectInfo()
    {
        return $this->hasOne(AcceptRejectInfo::class, 'application_id', 'application_id');
    }
    public function banks()
    {
        return $this->hasOne(BeneficiaryBankDetail::class, 'application_id', 'application_id');
    }
}
