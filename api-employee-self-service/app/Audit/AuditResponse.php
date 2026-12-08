<?php

namespace App\Audit;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * What the audit needs from the response: status, file or not, and the JSON body for success/message.
 * Read from a Laravel response, or after exit() from PHP itself (status, headers sent with header(), and the body
 * still waiting in the output buffer, read without removing it).
 */
class AuditResponse
{
    private const MAX_BODY = 2 * 1024 * 1024;

    public function __construct(
        public int $status,
        public string $contentType = '',
        public string $disposition = '',
        public ?string $body = null,
        public bool $file = false,
        public ?string $fileName = null,
    ) {
    }

    public static function fromResponse(mixed $response): self
    {
        $status = $response instanceof Response ? $response->getStatusCode() : (int) http_response_code();
        $headers = $response instanceof Response ? $response->headers : null;
        $type = (string) ($headers?->get('Content-Type') ?? '');
        $disposition = (string) ($headers?->get('Content-Disposition') ?? '');
        $file = $response instanceof BinaryFileResponse || $response instanceof StreamedResponse;
        $fileName = null;
        if ($response instanceof BinaryFileResponse) {
            try {
                $fileName = $response->getFile()->getFilename();
            } catch (Throwable) {
                // fall back to the header
            }
        }
        $body = null;
        if (!$file && $response instanceof Response) {
            try {
                $content = $response->getContent();
                $body = is_string($content) && strlen($content) <= self::MAX_BODY ? $content : null;
            } catch (Throwable) {
                $body = null;
            }
        }

        return new self($status, $type, $disposition, $body, $file, $fileName);
    }

    public static function fromGlobals(): self
    {
        $status = (int) (http_response_code() ?: 200);
        $type = '';
        $disposition = '';
        foreach (headers_list() as $header) {
            [$name, $value] = array_pad(explode(':', $header, 2), 2, '');
            $name = strtolower(trim($name));
            if ($name === 'content-type') $type = trim($value);
            if ($name === 'content-disposition') $disposition = trim($value);
        }
        $body = null;
        if (ob_get_level() > 0) {
            $content = ob_get_contents();
            $body = is_string($content) && $content !== '' && strlen($content) <= self::MAX_BODY ? $content : null;
        }

        return new self($status, $type, $disposition, $body);
    }

    public function isFile(): bool
    {
        if ($this->file || stripos($this->disposition, 'attachment') !== false) return true;
        $type = strtolower($this->contentType);

        return $type !== '' && preg_match('#(spreadsheet|excel|pdf|csv|octet-stream|zip|msword|wordprocessing)#', $type) === 1;
    }

    /** The body as an array when it is JSON, else null (a body cut by the output buffer is simply not JSON). */
    public function json(): ?array
    {
        if ($this->body === null || $this->isFile()) return null;
        $first = ltrim(substr($this->body, 0, 20))[0] ?? '';
        if ($first !== '{' && $first !== '[') return null;
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function fileName(): ?string
    {
        if ($this->fileName) return $this->fileName;
        if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $this->disposition, $m)) return rawurldecode(trim($m[1]));

        return null;
    }
}
