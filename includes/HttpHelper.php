<?php

namespace AIConnector;

class HttpHelper {
    /**
     * Make an HTTP GET request.
     * Uses cURL if available, falls back to file_get_contents, then CLI curl.
     *
     * @param string $url
     * @param array $headers Array of "Header: value" strings
     * @return array ['body' => string, 'http_code' => int, 'error' => string|null]
     */
    public static function getJson($url, $headers = []) {
        if (function_exists('curl_init')) {
            return self::getWithCurl($url, $headers);
        }

        if (in_array('https', stream_get_wrappers())) {
            return self::getWithStream($url, $headers);
        }

        return self::getWithExec($url, $headers);
    }

    private static function getWithCurl($url, $headers) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'body' => $response ?: '',
            'http_code' => $httpCode,
            'error' => $error ?: null,
        ];
    }

    private static function getWithStream($url, $headers) {
        $headerString = implode("\r\n", $headers) . "\r\n";

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $headerString,
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            $lastError = error_get_last();
            return [
                'body' => '',
                'http_code' => 0,
                'error' => $lastError['message'] ?? 'HTTP request failed',
            ];
        }

        $httpCode = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('/^HTTP\/[\d.]+ (\d+)/', $header, $matches)) {
                    $httpCode = (int)$matches[1];
                }
            }
        }

        return [
            'body' => $response,
            'http_code' => $httpCode,
            'error' => null,
        ];
    }

    private static function getWithExec($url, $headers) {
        $curlBin = null;
        foreach (['/usr/bin/curl', '/usr/local/bin/curl', '/bin/curl'] as $path) {
            if (file_exists($path)) {
                $curlBin = $path;
                break;
            }
        }
        if (!$curlBin) {
            $which = trim(shell_exec('which curl 2>/dev/null') ?? '');
            if ($which && file_exists($which)) {
                $curlBin = $which;
            }
        }
        if (!$curlBin) {
            return [
                'body' => '',
                'http_code' => 0,
                'error' => 'No HTTP transport available.',
            ];
        }

        $cmd = escapeshellarg($curlBin)
            . ' -s -w "\n%{http_code}" --max-time 30';

        foreach ($headers as $h) {
            $cmd .= ' -H ' . escapeshellarg($h);
        }

        $cmd .= ' ' . escapeshellarg($url) . ' 2>&1';

        $output = shell_exec($cmd);

        if ($output === null) {
            return [
                'body' => '',
                'http_code' => 0,
                'error' => 'curl CLI execution failed',
            ];
        }

        $lines = explode("\n", rtrim($output));
        $httpCode = (int)array_pop($lines);
        $body = implode("\n", $lines);

        return [
            'body' => $body,
            'http_code' => $httpCode,
            'error' => null,
        ];
    }

    /**
     * Make an HTTP POST request with JSON body.
     * Uses cURL if available, falls back to file_get_contents.
     *
     * @param string $url
     * @param array $data JSON-encodable data
     * @param array $headers Array of "Header: value" strings
     * @return array ['body' => string, 'http_code' => int, 'error' => string|null]
     */
    public static function postJson($url, $data, $headers = []) {
        $jsonData = json_encode($data);
        
        if (function_exists('curl_init')) {
            return self::postWithCurl($url, $jsonData, $headers);
        }
        
        if (in_array('https', stream_get_wrappers())) {
            return self::postWithStream($url, $jsonData, $headers);
        }
        
        return self::postWithExec($url, $jsonData, $headers);
    }

    private static function postWithCurl($url, $jsonData, $headers) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        return [
            'body' => $response ?: '',
            'http_code' => $httpCode,
            'error' => $error ?: null,
        ];
    }

    private static function postWithStream($url, $jsonData, $headers) {
        $headerString = implode("\r\n", $headers) . "\r\n";
        
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $headerString,
                'content' => $jsonData,
                'timeout' => 120,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        
        $response = @file_get_contents($url, false, $context);
        
        if ($response === false) {
            $lastError = error_get_last();
            return [
                'body' => '',
                'http_code' => 0,
                'error' => $lastError['message'] ?? 'HTTP request failed',
            ];
        }
        
        // Parse HTTP response code from $http_response_header
        $httpCode = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('/^HTTP\/[\d.]+ (\d+)/', $header, $matches)) {
                    $httpCode = (int)$matches[1];
                }
            }
        }
        
        return [
            'body' => $response,
            'http_code' => $httpCode,
            'error' => null,
        ];
    }

    /**
     * Make a streaming HTTP POST request with JSON body.
     * Calls $onData($chunk) for each chunk received.
     * Requires cURL.
     *
     * @param string $url
     * @param array $data JSON-encodable data
     * @param array $headers Array of "Header: value" strings
     * @param callable $onData Called with each raw chunk of data
     * @return array ['http_code' => int, 'error' => string|null]
     */
    public static function postJsonStream($url, $data, $headers, callable $onData) {
        $jsonData = json_encode($data);

        if (!function_exists('curl_init')) {
            return ['http_code' => 0, 'error' => 'Streaming requires the PHP cURL extension.'];
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $chunk) use ($onData) {
            $onData($chunk);
            return strlen($chunk);
        });

        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => $httpCode,
            'error' => $error ?: null,
        ];
    }

    private static function postWithExec($url, $jsonData, $headers) {
        $curlBin = null;
        foreach (['/usr/bin/curl', '/usr/local/bin/curl', '/bin/curl'] as $path) {
            if (file_exists($path)) {
                $curlBin = $path;
                break;
            }
        }
        if (!$curlBin) {
            $which = trim(shell_exec('which curl 2>/dev/null') ?? '');
            if ($which && file_exists($which)) {
                $curlBin = $which;
            }
        }
        if (!$curlBin) {
            return [
                'body' => '',
                'http_code' => 0,
                'error' => 'No HTTP transport available: PHP curl extension not loaded, PHP openssl extension not loaded, and curl CLI not found.',
            ];
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'ai_req_');
        file_put_contents($tmpFile, $jsonData);

        $cmd = escapeshellarg($curlBin)
            . ' -s -w "\n%{http_code}" --max-time 120'
            . ' -X POST'
            . ' --data-binary @' . escapeshellarg($tmpFile);

        foreach ($headers as $h) {
            $cmd .= ' -H ' . escapeshellarg($h);
        }

        $cmd .= ' ' . escapeshellarg($url) . ' 2>&1';

        $output = shell_exec($cmd);
        @unlink($tmpFile);

        if ($output === null) {
            return [
                'body' => '',
                'http_code' => 0,
                'error' => 'curl CLI execution failed',
            ];
        }

        $lines = explode("\n", rtrim($output));
        $httpCode = (int)array_pop($lines);
        $body = implode("\n", $lines);

        return [
            'body' => $body,
            'http_code' => $httpCode,
            'error' => null,
        ];
    }
}
