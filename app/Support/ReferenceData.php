<?php

namespace App\Support;

final class ReferenceData
{
    public static function countries(): array
    {
        return [
            'United Kingdom' => 'United Kingdom',
            'Ireland' => 'Ireland',
            'United States' => 'United States',
            'Canada' => 'Canada',
            'Australia' => 'Australia',
            'New Zealand' => 'New Zealand',
            'India' => 'India',
            'Pakistan' => 'Pakistan',
            'Bangladesh' => 'Bangladesh',
            'Sri Lanka' => 'Sri Lanka',
            'South Africa' => 'South Africa',
            'Nigeria' => 'Nigeria',
            'Ghana' => 'Ghana',
            'Kenya' => 'Kenya',
            'Zimbabwe' => 'Zimbabwe',
            'United Arab Emirates' => 'United Arab Emirates',
            'Saudi Arabia' => 'Saudi Arabia',
            'Qatar' => 'Qatar',
            'Kuwait' => 'Kuwait',
            'Bahrain' => 'Bahrain',
            'Oman' => 'Oman',
            'France' => 'France',
            'Germany' => 'Germany',
            'Italy' => 'Italy',
            'Spain' => 'Spain',
            'Portugal' => 'Portugal',
            'Netherlands' => 'Netherlands',
            'Belgium' => 'Belgium',
            'Switzerland' => 'Switzerland',
            'Austria' => 'Austria',
            'Denmark' => 'Denmark',
            'Sweden' => 'Sweden',
            'Norway' => 'Norway',
            'Finland' => 'Finland',
            'Poland' => 'Poland',
            'Czechia' => 'Czechia',
            'Romania' => 'Romania',
            'Greece' => 'Greece',
            'Turkey' => 'Turkey',
            'China' => 'China',
            'Hong Kong' => 'Hong Kong',
            'Japan' => 'Japan',
            'South Korea' => 'South Korea',
            'Singapore' => 'Singapore',
            'Malaysia' => 'Malaysia',
            'Thailand' => 'Thailand',
            'Philippines' => 'Philippines',
            'Indonesia' => 'Indonesia',
            'Vietnam' => 'Vietnam',
            'Brazil' => 'Brazil',
            'Argentina' => 'Argentina',
            'Chile' => 'Chile',
            'Colombia' => 'Colombia',
            'Mexico' => 'Mexico',
            'Egypt' => 'Egypt',
            'Morocco' => 'Morocco',
            'Israel' => 'Israel',
            'Russia' => 'Russia',
            'Ukraine' => 'Ukraine',
            'Global' => 'Global',
        ];
    }

    public static function currencies(): array
    {
        return [
            'GBP' => 'GBP - Pound Sterling',
            'EUR' => 'EUR - Euro',
            'USD' => 'USD - US Dollar',
            'CAD' => 'CAD - Canadian Dollar',
            'AUD' => 'AUD - Australian Dollar',
            'NZD' => 'NZD - New Zealand Dollar',
            'INR' => 'INR - Indian Rupee',
            'PKR' => 'PKR - Pakistani Rupee',
            'BDT' => 'BDT - Bangladeshi Taka',
            'LKR' => 'LKR - Sri Lankan Rupee',
            'ZAR' => 'ZAR - South African Rand',
            'NGN' => 'NGN - Nigerian Naira',
            'GHS' => 'GHS - Ghanaian Cedi',
            'KES' => 'KES - Kenyan Shilling',
            'AED' => 'AED - UAE Dirham',
            'SAR' => 'SAR - Saudi Riyal',
            'QAR' => 'QAR - Qatari Riyal',
            'KWD' => 'KWD - Kuwaiti Dinar',
            'BHD' => 'BHD - Bahraini Dinar',
            'OMR' => 'OMR - Omani Rial',
            'CHF' => 'CHF - Swiss Franc',
            'DKK' => 'DKK - Danish Krone',
            'SEK' => 'SEK - Swedish Krona',
            'NOK' => 'NOK - Norwegian Krone',
            'PLN' => 'PLN - Polish Zloty',
            'JPY' => 'JPY - Japanese Yen',
            'CNY' => 'CNY - Chinese Yuan',
            'HKD' => 'HKD - Hong Kong Dollar',
            'SGD' => 'SGD - Singapore Dollar',
            'MYR' => 'MYR - Malaysian Ringgit',
            'BRL' => 'BRL - Brazilian Real',
            'MXN' => 'MXN - Mexican Peso',
        ];
    }

    public static function timezones(): array
    {
        $zones = timezone_identifiers_list();
        $preferred = ['Europe/London', 'UTC'];
        $ordered = array_values(array_unique(array_merge($preferred, $zones)));

        return array_combine($ordered, $ordered) ?: ['UTC' => 'UTC'];
    }

    public static function payrollTaxModes(): array
    {
        return [
            'manual' => 'Manual',
            'uk_paye' => 'UK PAYE',
            'uk_cis' => 'UK CIS',
            'statutory_rules' => 'Statutory rules',
            'custom' => 'Custom',
        ];
    }

    public static function ukMaritalStatuses(): array
    {
        return [
            'Single' => 'Single',
            'Married or in a civil partnership' => 'Married or in a civil partnership',
            'Separated' => 'Separated',
            'Divorced or civil partnership dissolved' => 'Divorced or civil partnership dissolved',
            'Widowed or surviving civil partner' => 'Widowed or surviving civil partner',
        ];
    }

    public static function optionValue(?string $value, array $options, ?string $default = null): ?string
    {
        $value = trim((string) $value);
        if ($value !== '' && array_key_exists($value, $options)) {
            return $value;
        }

        return $default;
    }
}
