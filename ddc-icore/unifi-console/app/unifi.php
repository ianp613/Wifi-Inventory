<?php
/**
 * Talks to a UniFi Network controller.
 *  - Classic controller (software, Cloud Key Gen1, port 8443): /api/login and /api/s/<site>/...
 *  - UniFi OS console (UDM, Cloud Key Gen2, port 443):        /api/auth/login and /proxy/network/api/s/<site>/...
 * "auto" tries classic first, then UniFi OS, and the result is remembered.
 */
class UnifiClient
{
    private ?string $type;
    private array $cookies = [];
    private ?string $csrf = null;
    private bool $in = false;

    public function __construct(private array $net)
    {
        $this->type = in_array($net['ctrl_type'] ?? '', ['classic', 'unifios'], true) ? $net['ctrl_type'] : null;
    }

    public function type(): ?string { return $this->type; }

    private function where(): string { return "{$this->net['host']}:{$this->net['port']}"; }

    /** @return array{0:int,1:?array} HTTP status and decoded JSON */
    private function send(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init("{$this->net['scheme']}://{$this->where()}$path");
        $headers = ['Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        if ($this->cookies) $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        if ($this->csrf && $method !== 'GET') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        $got = [];
        $verify = !empty($this->net['verify_tls']);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'ddc-unifi-console/' . APP_VERSION,
            CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$got) {
                $p = explode(':', $line, 2);
                if (count($p) === 2) $got[strtolower(trim($p[0]))][] = trim($p[1]);
                return strlen($line);
            },
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

        $raw = curl_exec($ch);
        if ($raw === false) {
            $errno = curl_errno($ch);
            $msg = curl_error($ch);
            throw new UnifiError(match (true) {
                in_array($errno, [51, 58, 59, 60, 64, 77, 83], true) => "The controller's TLS certificate could not be verified ($msg). If it uses a self-signed certificate, untick \"Verify TLS certificate\" for this network.",
                $errno === 35 => "TLS handshake with {$this->where()} failed. Check that the scheme (http or https) matches the port.",
                $errno === 28 => "{$this->where()} did not answer in time.",
                $errno === 7  => "Connection refused by {$this->where()}. Check the host, port and scheme.",
                $errno === 6  => "Host \"{$this->net['host']}\" could not be found.",
                default       => "Cannot reach {$this->where()}: $msg",
            });
        }
        foreach ($got['set-cookie'] ?? [] as $c) {
            [$n, $v] = explode('=', explode(';', $c)[0], 2) + [1 => ''];
            if ($n !== '') $this->cookies[trim($n)] = $v;
        }
        if (!empty($got['x-csrf-token'][0]))         $this->csrf = $got['x-csrf-token'][0];
        if (!empty($got['x-updated-csrf-token'][0])) $this->csrf = $got['x-updated-csrf-token'][0];

        $json = json_decode((string) $raw, true);
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), is_array($json) ? $json : null];
    }

    private function httpMessage(int $st): string
    {
        return match (true) {
            $st === 404 => "Nothing answered at the expected controller address on {$this->where()} (HTTP 404). Check the scheme, host and port.",
            $st >= 500  => "The controller returned an error (HTTP $st).",
            default     => "Unexpected response from the controller (HTTP $st).",
        };
    }

    public function login(): void
    {
        $cred = ['username' => $this->net['username'], 'password' => $this->net['password'], 'remember' => false];
        $rejected = new UnifiError('The controller rejected the username or password.');

        if ($this->type !== 'unifios') {
            [$st, $j] = $this->send('POST', '/api/login', $cred);
            if ($st === 200 && ($j['meta']['rc'] ?? '') === 'ok') { $this->type = 'classic'; $this->in = true; return; }
            if (isset($j['meta']['rc'])) throw $rejected;                       // a classic controller answered: wrong credentials
            if ($this->type === 'classic') throw new UnifiError($this->httpMessage($st));
        }
        [$st] = $this->send('POST', '/api/auth/login', $cred + ['strict' => true]);
        if ($st === 200) { $this->type = 'unifios'; $this->in = true; return; }
        if (in_array($st, [400, 401, 403], true)) throw $rejected;
        throw new UnifiError($this->httpMessage($st));
    }

    public function logout(): void
    {
        if (!$this->in) return;
        try { $this->send('POST', $this->type === 'unifios' ? '/api/auth/logout' : '/api/logout', []); } catch (Throwable) {}
        $this->in = false;
    }

    private function api(string $method, string $path, ?array $body = null): array
    {
        if (!$this->in) throw new UnifiError('Not signed in to the controller.');
        $prefix = ($this->type === 'unifios' ? '/proxy/network' : '') . '/api/s/' . rawurlencode($this->net['site_id']);
        [$st, $j] = $this->send($method, $prefix . $path, $body);
        if (($j['meta']['rc'] ?? null) === 'ok') return $j['data'] ?? [];
        $msg = (string) ($j['meta']['msg'] ?? '');
        throw new UnifiError(match (true) {
            $msg === 'api.err.NoSiteContext'                  => "Site ID \"{$this->net['site_id']}\" was not found on this controller.",
            $msg === 'api.err.LoginRequired' || $st === 401   => 'The controller session was rejected. Please try again.',
            $msg === 'api.err.NoPermission' || $st === 403    => 'This controller account is not allowed to do that. Use an administrator account.',
            $msg !== ''                                       => "The controller refused the request ($msg).",
            default                                           => $this->httpMessage($st),
        });
    }

    public function wlans(): array      { return $this->api('GET', '/rest/wlanconf'); }
    public function vouchers(): array   { return $this->api('GET', '/stat/voucher'); }

    /** The site's guest portal settings, or [] when they cannot be read. */
    public function guestAccess(): array
    {
        try {
            foreach ($this->api('GET', '/rest/setting') as $s) if (($s['key'] ?? '') === 'guest_access') return $s;
        } catch (UnifiError) {}
        return [];
    }

    public function setMacList(string $wlanId, array $macs): void
    {
        $this->api('PUT', '/rest/wlanconf/' . rawurlencode($wlanId), ['mac_filter_list' => array_values($macs)]);
    }

    /**
     * $quota: 1 = single-use, N = usable by N devices, 0 = unlimited uses. Limits are optional (0 = none):
     * $dataMb is a data cap in MB, $downKbps/$upKbps are speed caps in kbps.
     */
    public function createVouchers(int $count, int $minutes, string $note, int $quota = 1, int $dataMb = 0, int $downKbps = 0, int $upKbps = 0): void
    {
        $body = ['cmd' => 'create-voucher', 'n' => $count, 'expire' => $minutes, 'quota' => $quota, 'note' => $note];
        if ($dataMb > 0)   $body['bytes'] = $dataMb;
        if ($downKbps > 0) $body['down'] = $downKbps;
        if ($upKbps > 0)   $body['up'] = $upKbps;
        $this->api('POST', '/cmd/hotspot', $body);
    }
}
