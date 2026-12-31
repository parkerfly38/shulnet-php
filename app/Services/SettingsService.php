<?php

namespace App\Services;

use App\Models\Setting;

class SettingsService
{
    /**
     * Get a setting value with optional default.
     */
    public function get(string $key, $default = null)
    {
        return Setting::get($key, $default);
    }

    /**
     * Set a setting value.
     */
    public function set(string $key, $value): void
    {
        Setting::set($key, $value);
    }

    /**
     * The synagogue's name as entered in Settings, for letters, invoices, emails and printouts.
     * Falls back to APP_NAME until an admin fills it in.
     */
    public function organizationName(): string
    {
        $name = trim((string) $this->get('site_name', ''));

        return $name !== '' ? $name : (string) config('app.name');
    }

    /**
     * Whether an admin has entered a real name, rather than leaving it blank or on a product default.
     */
    public function hasOrganizationName(): bool
    {
        $name = mb_strtolower(trim((string) $this->get('site_name', '')));

        return $name !== '' && ! in_array($name, ['shulnet', 'shulnet portal', 'laravel'], true);
    }

    /**
     * Check if using Israel calendar settings.
     */
    public function isIsrael(): bool
    {
        return $this->get('jewish_calendar_location', 'diaspora') === 'israel';
    }

    /**
     * Check if using triennial Torah reading cycle.
     */
    public function isTriennialCycle(): bool
    {
        return $this->get('torah_reading_cycle', 'annual') === 'triennial';
    }

    /**
     * Get candle lighting offset in minutes.
     */
    public function getCandleLightingOffset(): int
    {
        $minutes = $this->get('shabbat_candle_lighting_offset', 18);

        return is_numeric($minutes) ? (int) $minutes : 18;
    }

    /**
     * Get Havdalah offset in minutes.
     */
    public function getHavdalahOffset(): int
    {
        $minutes = $this->get('havdalah_offset', 42);

        return is_numeric($minutes) ? (int) $minutes : 42;
    }

    /**
     * Get currency code.
     */
    public function getCurrency(): string
    {
        return $this->get('currency', 'USD');
    }

    /**
     * Get SMTP configuration as array.
     */
    public function getSmtpConfig(): array
    {
        return [
            'host' => $this->get('smtp_host', 'smtp.mailtrap.io'),
            'port' => $this->get('smtp_port', '2525'),
            'username' => $this->get('smtp_username', ''),
            'password' => $this->get('smtp_password', ''),
            'encryption' => $this->get('smtp_encryption', 'tls'),
            'from_address' => $this->get('mail_from_address', 'noreply@example.com'),
            'from_name' => $this->get('mail_from_name', 'Shulnet Portal'),
        ];
    }

    /**
     * Get email template configuration.
     */
    public function getEmailTemplateConfig(): array
    {
        return [
            'header_color' => $this->get('email_header_color', '#1e40af'),
            'footer_text' => $this->get('email_footer_text', 'Thank you for being part of our community.'),
        ];
    }

    /**
     * Get PDF template configuration.
     */
    public function getPdfTemplateConfig(): array
    {
        return [
            'header_logo_url' => $this->get('pdf_header_logo_url', ''),
            'footer_text' => $this->get('pdf_footer_text', ''),
        ];
    }
}
