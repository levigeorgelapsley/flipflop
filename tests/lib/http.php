<?php
declare(strict_types=1);

final class TestClient
{
    public string $base = 'http://localhost/paws-e2e';
    private array $cookies = [];
    public int $status = 0;
    public string $body = '';
    public array $headers = [];

    public function get(string $path): self
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $fields = [], bool $withCsrf = true): self
    {
        if ($withCsrf && !isset($fields['_csrf'])) {
            $fields['_csrf'] = $this->csrf();
        }
        return $this->request('POST', $path, $fields);
    }

    public function csrf(): string
    {
        if (preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m)) {
            return $m[1];
        }
        // Fetch a page that has a form to get a token for this session.
        $this->get('login');
        if (preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m)) {
            return $m[1];
        }
        return '';
    }

    public function login(string $email, string $password = TEST_PASSWORD): self
    {
        $this->get('login');
        return $this->post('login', ['email' => $email, 'password' => $password]);
    }

    public function cookieHeader(): string
    {
        return implode("; ", array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
    }

    public function location(): string
    {
        return $this->headers['location'] ?? '';
    }

    private function request(string $method, string $path, array $fields = []): self
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        $cookie = implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $cookie !== '' ? ["Cookie: $cookie"] : [],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $raw = (string) curl_exec($ch);
        $this->status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $this->headers = [];
        foreach (explode("\r\n", substr($raw, 0, $headerSize)) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $k = strtolower(trim($k));
                $v = trim($v);
                $this->headers[$k] = $v;
                if ($k === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', $v, $m)) {
                    $this->cookies[$m[1]] = $m[2];
                }
            }
        }
        $this->body = substr($raw, $headerSize);
        return $this;
    }
}

function on_e2e_db(callable $fn): mixed
{
    return with_db('paws_e2e', $fn);
}
