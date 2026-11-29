<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogTransportInterface;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogConfig;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryFailed;

/**
 * Sends syslog messages over UDP (RFC 5426, one datagram per message), TCP (RFC 6587) or TLS
 * (RFC 5425). TCP and TLS send a batch over one connection with octet-counting framing.
 *
 * TLS always verifies the server's certificate chain and name, against WordPress's CA bundle or
 * the file the `lunarshield_syslog_ca_file` filter returns (for a private CA). There is no way to
 * turn verification off.
 *
 * A hostname is looked up once and remembered for an hour (a failed lookup for a minute), so a
 * slow DNS server can't add a lookup to every delivery. IPv6 servers are reached by address; a
 * hostname is looked up for IPv4 only.
 */
final class SocketSyslogTransport implements SyslogTransportInterface
{
    public const ADDRESS_TRANSIENT = 'lunarshield_syslog_address';
    /** The filter's name; written out in apply_filters() so Plugin Check can see its prefix. */
    public const CA_FILE_FILTER = 'lunarshield_syslog_ca_file';

    private const ADDRESS_TTL = 3600;
    private const FAILED_LOOKUP_TTL = 60;
    private const TIMEOUT = 2;

    public function __construct(private readonly string $caBundle)
    {
    }

    public function send(SyslogConfig $config, array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $ip = $this->address($config->host);
        $address = sprintf(str_contains($ip, ':') ? '[%s]:%d' : '%s:%d', $ip, $config->port);

        if ($config->transport === 'udp') {
            $this->sendDatagrams($address, $messages);
        } else {
            $this->sendStream($address, $config, $messages);
        }
    }

    /**
     * @param list<string> $messages
     */
    private function sendDatagrams(string $address, array $messages): void
    {
        $socket = @stream_socket_client('udp://' . $address); // UDP: no handshake, so this never waits on the server.
        if (!is_resource($socket)) {
            throw SyslogDeliveryFailed::connect();
        }

        try {
            foreach ($messages as $message) {
                if (@stream_socket_sendto($socket, $message) !== strlen($message)) {
                    throw SyslogDeliveryFailed::send();
                }
            }
        } finally {
            fclose($socket); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a network socket, not a file.
        }
    }

    /**
     * @param list<string> $messages
     */
    private function sendStream(string $address, SyslogConfig $config, array $messages): void
    {
        $context = stream_context_create();
        $socket = @stream_socket_client('tcp://' . $address, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw SyslogDeliveryFailed::connect();
        }

        try {
            stream_set_timeout($socket, self::TIMEOUT);
            if ($config->transport === 'tls') {
                $this->startTls($socket, $config->host);
            }

            $frames = '';
            foreach ($messages as $message) {
                $frames .= strlen($message) . ' ' . $message;
            }
            $this->write($socket, $frames);
        } finally {
            fclose($socket); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a network socket, not a file.
        }
    }

    /**
     * @param resource $socket
     */
    private function startTls($socket, string $host): void
    {
        $caFile = (string) apply_filters('lunarshield_syslog_ca_file', $this->caBundle);
        $options = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => trim($host, '[]'),
            'SNI_enabled' => true,
        ];
        if ($caFile !== '' && is_readable($caFile)) {
            $options['cafile'] = $caFile;
        }
        stream_context_set_options($socket, ['ssl' => $options]);

        $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        if (@stream_socket_enable_crypto($socket, true, $method) !== true) {
            throw SyslogDeliveryFailed::tls();
        }
    }

    /**
     * @param resource $socket
     */
    private function write($socket, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to a network socket, not a file.
            if ($written === false || $written === 0) {
                throw SyslogDeliveryFailed::send();
            }
            $data = substr($data, $written);
        }
    }

    private function address(string $host): string
    {
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return $literal;
        }

        $remembered = get_transient(self::ADDRESS_TRANSIENT);
        if (is_array($remembered) && ($remembered['host'] ?? null) === $host && is_string($remembered['ip'] ?? null)) {
            $ip = $remembered['ip'];
        } else {
            $ips = gethostbynamel($host);
            $ip = is_array($ips) && $ips !== [] ? (string) $ips[0] : '';
            set_transient(self::ADDRESS_TRANSIENT, ['host' => $host, 'ip' => $ip], $ip !== '' ? self::ADDRESS_TTL : self::FAILED_LOOKUP_TTL);
        }

        if ($ip === '') {
            throw SyslogDeliveryFailed::resolve();
        }

        return $ip;
    }
}
