<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A guest identity document type (FR-6.2).
 */
enum DocumentType: string
{
    use HasLabels;

    private const LABELS = 'document_type';

    case Passport = 'passport';
    case NationalId = 'national_id';
    case DrivingLicence = 'driving_licence';
    case ResidencePermit = 'residence_permit';
    case Other = 'other';
}
