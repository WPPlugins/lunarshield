<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\PersonalDataEventsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Application\Events\DataSubject;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Application\Services\AnonymizingEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;

/**
 * LunarShield's part of WordPress's privacy tools (Tools → Export / Erase Personal Data, and the
 * Privacy Policy Guide). Core checks the capability and the request before calling the exporter
 * and eraser. A person is matched by the email in the request: their account (if any), and the
 * username tried being their email or their login name. Only the current site's events are used.
 * Erasing blanks the personal fields and keeps each event, so attack counts stay right.
 */
final class PrivacyController
{
    public const KEY = 'lunarshield';
    public const GROUP_ID = 'lunarshield-security-events';
    public const PER_PAGE = 100;

    public function __construct(
        private readonly PersonalDataEventsInterface $events,
        private readonly UserDirectoryInterface $users,
        private readonly RequestContextInterface $request,
        private readonly SettingsRepositoryInterface $settings
    ) {
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public function registerExporter(array $exporters): array
    {
        $exporters[self::KEY] = [
            'exporter_friendly_name' => __('LunarShield security events', 'lunarshield'),
            'callback' => [$this, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public function registerEraser(array $erasers): array
    {
        $erasers[self::KEY] = [
            'eraser_friendly_name' => __('LunarShield security events', 'lunarshield'),
            'callback' => [$this, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function export(string $email, int $page = 1): array
    {
        $result = $this->events->findForPerson($this->person($email), max(1, $page), self::PER_PAGE);

        return [
            'data' => array_map($this->exportItem(...), $result->events),
            'done' => $result->page >= $result->totalPages(),
        ];
    }

    /**
     * Blanks one batch per call; core calls again with the next page until done.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(string $email, int $page = 1): array
    {
        $erased = $this->events->eraseForPerson($this->person($email), self::PER_PAGE);

        return [
            'items_removed' => $erased > 0,
            'items_retained' => false,
            'messages' => [],
            'done' => $erased < self::PER_PAGE,
        ];
    }

    /** admin_init: the suggested text in Settings → Privacy → Policy Guide. */
    public function addPolicyContent(): void
    {
        if (is_admin() && function_exists('wp_add_privacy_policy_content')) {
            wp_add_privacy_policy_content('LunarShield', wp_kses_post($this->policyText()));
        }
    }

    /** Suggested privacy policy text that follows the current settings. */
    public function policyText(): string
    {
        $days = EventRetention::clampDays($this->settings->get(EventRetention::SETTING, EventRetention::DEFAULT_DAYS));

        $paragraphs = [
            __('When you log in to this site, or try to, we record the time, your IP address, the username or email you entered, your browser\'s user agent and whether the login worked. We use this only to protect the site against password-guessing attacks, for example to block an address after too many failed attempts.', 'lunarshield'),
            sprintf(
                /* translators: %d: number of days security events are kept */
                _n('These records are kept for %d day and then deleted automatically.', 'These records are kept for %d days and then deleted automatically.', $days, 'lunarshield'),
                $days
            ),
        ];
        if ((bool) $this->settings->get(AnonymizingEventRecorder::SETTING, false)) {
            $paragraphs[] = __('IP addresses are shortened before they are stored, so they identify a network rather than a single device.', 'lunarshield');
        }
        if ((bool) $this->settings->get('logging_enabled', false)) {
            $paragraphs[] = __('The type of each event, the IP address and the sign-in method may also be written to the server log, which is kept according to the hosting provider\'s settings.', 'lunarshield');
        }
        if (SyslogSettings::config($this->settings->getAll()) !== null) {
            $paragraphs[] = __('These records are also sent to our security log server shortly after they happen, and kept there according to that server\'s retention settings.', 'lunarshield');
        }
        $paragraphs[] = __('You can ask us for a copy of these records, or ask us to erase them.', 'lunarshield');

        return '<p class="privacy-policy-tutorial">' . esc_html__('LunarShield records login activity to protect your site. The suggested text below follows your current LunarShield settings; review it if you change them.', 'lunarshield') . '</p>'
            . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'lunarshield') . '</strong> '
            . implode('</p><p>', array_map('esc_html', $paragraphs)) . '</p>';
    }

    private function person(string $email): DataSubject
    {
        $account = $this->users->accountByEmail($email);
        $usernames = [$email];
        if ($account !== null && $account['login'] !== '') {
            $usernames[] = $account['login'];
        }

        return new DataSubject($account['id'] ?? null, $usernames, $this->request->siteId());
    }

    /**
     * @return array{group_id: string, group_label: string, group_description: string, item_id: string, data: list<array{name: string, value: string}>}
     */
    private function exportItem(SecurityEvent $event): array
    {
        $fields = [
            __('Time', 'lunarshield') => gmdate('Y-m-d H:i:s', $event->occurredAt) . ' UTC',
            __('Event', 'lunarshield') => $event->type->label(),
            __('IP address', 'lunarshield') => $event->ip,
            __('Username entered', 'lunarshield') => $event->username,
            __('Browser (user agent)', 'lunarshield') => $event->userAgent,
            __('Sign-in method', 'lunarshield') => $event->channel,
        ];

        $data = [];
        foreach ($fields as $name => $value) {
            if ($value !== '') {
                $data[] = ['name' => (string) $name, 'value' => $value];
            }
        }

        return [
            'group_id' => self::GROUP_ID,
            'group_label' => __('Security events', 'lunarshield'),
            'group_description' => __('Logins, failed logins and changes recorded by LunarShield to protect the site.', 'lunarshield'),
            'item_id' => 'lunarshield-event-' . (string) $event->id,
            'data' => $data,
        ];
    }
}
