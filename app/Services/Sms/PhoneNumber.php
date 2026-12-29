<?php

namespace App\Services\Sms;

/** Turns phone numbers as people write them into the one form Twilio uses, such as +12125550123. */
class PhoneNumber
{
    /** Null when it can't be a full phone number. */
    public static function normalize(?string $number): ?string
    {
        $number = trim((string) $number);

        // Letters mean an extension or a note, so it isn't a number that can be texted.
        if ($number === '' || preg_match('/[^\d\s()+.\-\/]/', $number)) {
            return null;
        }

        $code = SmsSettings::countryCode();
        $digits = preg_replace('/\D/', '', $number);
        $international = str_starts_with($number, '+');

        if (! $international) {
            $dialOut = $code === '1' ? '011' : '00';

            if (str_starts_with($digits, $dialOut)) {
                $digits = substr($digits, strlen($dialOut));
            } elseif (! (str_starts_with($digits, $code) && strlen($digits) > 10)) {
                $digits = $code.($code === '1' ? $digits : ltrim($digits, '0'));
            }
        }

        $valid = str_starts_with($digits, '1')
            ? preg_match('/^1[2-9]\d{2}[2-9]\d{6}$/', $digits)
            : preg_match('/^[2-9]\d{7,14}$/', $digits);

        return $valid ? '+'.$digits : null;
    }
}
