<?php

namespace App\Modules\ServiceBooking\Enums;

/** KYC documents. What a provider must upload depends on whether they are an individual or a business. */
enum DocumentType: string
{
    case Identity = 'identity';                       // government photo ID (Aadhaar, passport, licence…)
    case AddressProof = 'address_proof';
    case Photo = 'photo';
    case Pan = 'pan';
    case BusinessRegistration = 'business_registration';
    case Gst = 'gst';
    case BankProof = 'bank_proof';                    // cancelled cheque / passbook page
    case Qualification = 'qualification';

    public function label(): string
    {
        return match ($this) {
            self::Identity => 'Government photo ID',
            self::AddressProof => 'Address proof',
            self::Photo => 'Profile photo',
            self::Pan => 'PAN card',
            self::BusinessRegistration => 'Business registration',
            self::Gst => 'GST certificate',
            self::BankProof => 'Bank proof (cancelled cheque / passbook)',
            self::Qualification => 'Qualification / certificate',
        };
    }

    /** Documents that must be uploaded AND verified before a provider can be approved. @return list<self> */
    public static function requiredFor(string $providerType): array
    {
        return $providerType === 'business'
            ? [self::Identity, self::BusinessRegistration, self::Pan]
            : [self::Identity, self::AddressProof];
    }
}
