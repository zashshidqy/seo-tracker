<?php

namespace App\Services\Seo\Crawler;

class IpSafetyClassifier
{
    /**
     * Blocked IPv4 CIDR ranges: unspecified, private, CGNAT, loopback, link-local/metadata,
     * documentation/benchmarking, multicast, and reserved/broadcast.
     *
     * @var list<array{0: string, 1: int}>
     */
    private const BLOCKED_IPV4_CIDRS = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /**
     * Blocked IPv6 CIDR ranges: unspecified, loopback, discard, documentation,
     * unique-local (including cloud IPv6 IMDS fd00:ec2::254), link-local, and multicast.
     *
     * @var list<array{0: string, 1: int}>
     */
    private const BLOCKED_IPV6_CIDRS = [
        ['::', 128],
        ['::1', 128],
        ['100::', 64],
        ['2001:db8::', 32],
        ['fc00::', 7],
        ['fe80::', 10],
        ['ff00::', 8],
    ];

    public function isPublicIp(string $ip): bool
    {
        $trimmed = trim($ip);

        if ($trimmed === '') {
            return false;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $this->isPublicIpv4($trimmed);
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return $this->isPublicIpv6($trimmed);
        }

        return false;
    }

    private function isPublicIpv4(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false || strlen($packed) !== 4) {
            return false;
        }

        foreach (self::BLOCKED_IPV4_CIDRS as [$network, $prefix]) {
            if ($this->matchesCidr($packed, $network, $prefix, 4)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicIpv6(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return false;
        }

        // Unwrap IPv4-mapped IPv6 addresses (::ffff:0:0/96) and validate embedded IPv4.
        if (str_starts_with($packed, str_repeat("\x00", 10)."\xFF\xFF")) {
            $embeddedIpv4 = inet_ntop(substr($packed, 12, 4));

            return $embeddedIpv4 !== false && $this->isPublicIpv4($embeddedIpv4);
        }

        foreach (self::BLOCKED_IPV6_CIDRS as [$network, $prefix]) {
            if ($this->matchesCidr($packed, $network, $prefix, 16)) {
                return false;
            }
        }

        return true;
    }

    private function matchesCidr(string $packedIp, string $network, int $prefixLength, int $byteLength): bool
    {
        $packedNetwork = inet_pton($network);
        if ($packedNetwork === false || strlen($packedNetwork) !== $byteLength) {
            return false;
        }

        $fullBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        if ($fullBytes > 0 && substr($packedIp, 0, $fullBytes) !== substr($packedNetwork, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($packedIp[$fullBytes]) & $mask) === (ord($packedNetwork[$fullBytes]) & $mask);
    }
}
