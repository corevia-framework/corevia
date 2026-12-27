<?php

declare(strict_types=1);

namespace Corevia\Http;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public array $headers = [],
        public string $body = '',
        public array $params = [],
        public array $attributes = []
    ) {}

    public static function fromGlobals(int $maxBytes = 65536): self
    {
        $length = $_SERVER['CONTENT_LENGTH'] ?? '0';
        // FastCGI represents an absent HTTP body length as an empty parameter.
        if ($length === '') {
            $length = '0';
        }
        if (preg_match('/^[0-9]+$/D', (string) $length) !== 1 || (int) $length > $maxBytes) {
            throw new \LengthException('PAYLOAD_TOO_LARGE');
        }
        $body = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($body === false || strlen($body) > $maxBytes) {
            throw new \LengthException('PAYLOAD_TOO_LARGE');
        }
        $headers = [];
        foreach (getallheaders() as $key => $value) {
            $headers[strtolower($key)] = $value;
        }
        $context = TrustedProxy::context($_SERVER, $headers);
        $uploads = [];
        if (str_starts_with(strtolower($headers['content-type'] ?? ''), 'multipart/form-data')) {
            foreach ($_FILES as $key => $record) {
                if (
                    !is_string($key) ||
                    !is_array($record) ||
                    !is_string($record['tmp_name'] ?? null) ||
                    !is_int($record['error'] ?? null) ||
                    !is_int($record['size'] ?? null)
                ) {
                    $uploads[(string) $key] = new UploadedFile('', UPLOAD_ERR_EXTENSION, 0);
                    continue;
                }
                $uploads[$key] = new UploadedFile(
                    $record['tmp_name'],
                    $record['error'],
                    $record['size']
                );
            }
        }
        return new self(
            $_SERVER['REQUEST_METHOD'],
            parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/',
            $headers,
            $body,
            attributes: [...$context, 'query' => $_GET, 'form' => $_POST, 'uploads' => $uploads]
        );
    }

    public function header(string $name, string $default = ''): string
    {
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === strtolower($name)) {
                return $value;
            }
        }
        return $default;
    }

    public function json(): array
    {
        $input = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($input)) {
            throw new \InvalidArgumentException('Expected a JSON object.');
        }
        return $input;
    }

    public function withParams(array $params): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->headers,
            $this->body,
            $params,
            $this->attributes
        );
    }
    public function withAttribute(string $key, mixed $value): self
    {
        return new self($this->method, $this->path, $this->headers, $this->body, $this->params, [
            ...$this->attributes,
            $key => $value
        ]);
    }
    public function input(): array
    {
        $type = strtolower(explode(';', $this->header('content-type'))[0]);
        if (
            $type === 'multipart/form-data' &&
            isset($this->attributes['form']) &&
            is_array($this->attributes['form'])
        ) {
            return $this->attributes['form'];
        }
        if ($type === 'application/json') {
            return $this->json();
        }
        if ($type !== 'application/x-www-form-urlencoded') {
            throw new \InvalidArgumentException('Use JSON or URL-encoded form input.');
        }
        parse_str($this->body, $values);
        return $values;
    }
    public function cookie(string $name): ?string
    {
        foreach (explode(';', $this->header('cookie')) as $cookie) {
            $parts = explode('=', trim($cookie), 2);
            if (count($parts) === 2 && $parts[0] === $name) {
                return rawurldecode($parts[1]);
            }
        }
        return null;
    }
}
