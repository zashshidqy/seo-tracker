<?php

namespace Tests\Unit;

use App\Services\Seo\Crawler\IpSafetyClassifier;
use PHPUnit\Framework\TestCase;

class IpSafetyClassifierTest extends TestCase
{
    public function test_classifier_blocks_all_non_public_ipv4_and_ipv6_ranges(): void
    {
        $classifier = new IpSafetyClassifier;

        $blockedIps = [
            '0.0.0.0',
            '10.0.0.1',
            '100.64.0.1',
            '100.127.255.254',
            '127.0.0.1',
            '127.255.255.254',
            '169.254.169.254',
            '172.16.0.1',
            '172.31.255.254',
            '192.168.1.1',
            '198.18.0.1',
            '224.0.0.1',
            '240.0.0.1',
            '255.255.255.255',
            '::',
            '::1',
            'fc00::1',
            'fd00:ec2::254',
            'fe80::1',
            'ff02::1',
            '2001:db8::1',
            '::ffff:127.0.0.1',
            '::ffff:169.254.169.254',
            '::ffff:10.0.0.5',
            'not-an-ip',
            '',
        ];

        foreach ($blockedIps as $ip) {
            $this->assertFalse($classifier->isPublicIp($ip), "Expected IP [{$ip}] to be blocked.");
        }
    }

    public function test_classifier_allows_public_unicast_ipv4_and_ipv6(): void
    {
        $classifier = new IpSafetyClassifier;

        $publicIps = [
            '1.1.1.1',
            '8.8.8.8',
            '93.184.216.34',
            '2606:2800:220:1:248:1893:25c8:1946',
            '::ffff:93.184.216.34',
        ];

        foreach ($publicIps as $ip) {
            $this->assertTrue($classifier->isPublicIp($ip), "Expected public IP [{$ip}] to be allowed.");
        }
    }
}
