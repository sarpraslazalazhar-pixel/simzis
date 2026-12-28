<?php

namespace App\Models;

use CodeIgniter\Model;

class OnboardingRequestModel extends Model
{
    protected $table          = 'onboarding_requests';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'request_code',
        'unit_id',
        'proposed_unit_name',
        'proposed_category_id',
        'proposed_region_id',
        'affiliation_type',
        'internal_type',
        'address',
        'postal_code',
        'province',
        'city',
        'district',
        'subdistrict',
        'applicant_name',
        'applicant_title',
        'applicant_email',
        'applicant_phone',
        'bank_name',
        'bank_account_number_enc',
        'bank_account_last4',
        'bank_account_holder',
        'notes',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'invitation_id',
    ];
}
