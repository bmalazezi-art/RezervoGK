<?php

namespace App\Support;

class PhoneNumber
{
    public const DIAL_CODES = ['XK' => '383', 'AL' => '355', 'MK' => '389', 'ME' => '382', 'NL' => '31', 'US' => '1', 'AU' => '61', 'CA' => '1', 'DE' => '49', 'AT' => '43', 'FR' => '33'];

    /** How a mobile number looks at home in each country; shown in the forms and in the error message. */
    private const LOCAL_EXAMPLES = [
        'XK' => '044 000 000', 'AL' => '069 000 0000', 'MK' => '070 000 000', 'ME' => '067 000 000', 'NL' => '06 0000 0000', 'US' => '212 555 0123',
        'AU' => '0400 000 000', 'CA' => '416 555 0123', 'DE' => '0151 0000 0000', 'AT' => '0660 000 0000', 'FR' => '06 00 00 00 00',
    ];

    public const PATTERN = '/^\+[1-9][0-9]{7,14}$/';

    /**
     * People type their number the way they say it ("044 123 456", "00383 44…", "38344…"), and the plain "+383…"
     * rule rejected those, which sent registrations back to the first step. Rewrite the common local forms into
     * the international form; anything else is left as typed for the validation rule to judge.
     */
    public static function international(string $phone, ?string $dialCode): string
    {
        $phone = preg_replace('/[\s().\/-]/', '', $phone);
        if (str_starts_with($phone, '00')) {
            return '+'.substr($phone, 2);
        }
        if (str_starts_with($phone, '+') || ! ctype_digit($phone)) {
            return $phone;
        }
        foreach (self::DIAL_CODES as $code) {
            // A German 0151… typed without its 0 also starts with 1, so a bare 1 counts only for the US and Canada.
            if (str_starts_with($phone, $code) && strlen($phone) >= 11 && ($code !== '1' || $dialCode === '1')) {
                return '+'.$phone;
            }
        }
        // US numbers are written without a leading 0: 212 555 0123.
        if ($dialCode === '1' && strlen($phone) === 10) {
            return '+1'.$phone;
        }
        if ($dialCode && str_starts_with($phone, '0') && strlen($phone) >= 8) {
            return '+'.$dialCode.substr($phone, 1);
        }

        return $phone;
    }

    /** The same number as it is dialled from abroad, e.g. "+49 151 0000 0000". */
    public static function example(?string $country): string
    {
        $country = isset(self::DIAL_CODES[$country]) ? $country : 'XK';

        return '+'.self::DIAL_CODES[$country].' '.preg_replace('/^0/', '', self::LOCAL_EXAMPLES[$country]);
    }

    public static function error(?string $country): string
    {
        return __('Numri i telefonit nuk duket i saktë. Shkruaje p.sh. :local ose :international.', [
            'local' => self::LOCAL_EXAMPLES[$country] ?? self::LOCAL_EXAMPLES['XK'], 'international' => self::example($country),
        ]);
    }
}
