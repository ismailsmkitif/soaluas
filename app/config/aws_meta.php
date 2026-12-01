<?php
/**
 * Mengambil metadata instance Amazon EC2 menggunakan IMDSv2 (atau fallback lokal).
 */

if (!defined('APP_RUNNING')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

function getEc2Metadata(): array
{
    $info = [
        'environment' => 'Local / Non-EC2',
        'instance_id' => '-',
        'private_ip'  => $_SERVER['SERVER_ADDR'] ?? gethostbyname(gethostname()),
        'az'          => '-',
        'hostname'    => gethostname() ?: 'localhost',
    ];

    // Ambil token IMDSv2 dengan timeout sangat singkat (0.3 detik) agar tidak lambat di lokal
    $tokenCtx = stream_context_create([
        'http' => [
            'method'        => 'PUT',
            'header'        => "X-aws-ec2-metadata-token-ttl-seconds: 60\r\n",
            'timeout'       => 0.3,
            'ignore_errors' => true,
        ],
    ]);

    $token = @file_get_contents('http://169.254.169.254/latest/api/token', false, $tokenCtx);
    if (!$token) {
        return $info;
    }

    $metaCtx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'header'        => "X-aws-ec2-metadata-token: {$token}\r\n",
            'timeout'       => 0.3,
            'ignore_errors' => true,
        ],
    ]);

    $instanceId = @file_get_contents('http://169.254.169.254/latest/meta-data/instance-id', false, $metaCtx);
    $privateIp  = @file_get_contents('http://169.254.169.254/latest/meta-data/local-ipv4', false, $metaCtx);
    $az         = @file_get_contents('http://169.254.169.254/latest/meta-data/placement/availability-zone', false, $metaCtx);

    if ($instanceId) {
        $info['environment'] = 'Amazon EC2 (VPC)';
        $info['instance_id'] = trim($instanceId);
    }
    if ($privateIp) {
        $info['private_ip'] = trim($privateIp);
    }
    if ($az) {
        $info['az'] = trim($az);
    }

    return $info;
}

