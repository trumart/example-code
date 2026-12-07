<?php

namespace App\DTO;

use Illuminate\Pagination\LengthAwarePaginator;

class ServiceResult
{
    public bool $success;

    public mixed $data;

    public ?string $message;

    public int $code;

    /** @var array<string, mixed>|null */
    public ?array $meta = null;

    /** @var array<string, string|null>|null */
    public ?array $links = null;

    /** @var array<string, list<string>>|null Ошибки по полям запроса (формат errors в ответе 422) */
    public ?array $errors = null;

    public function __construct(
        bool $success,
        mixed $data = null,
        ?string $message = null,
        int $code = 200
    ) {
        $this->success = $success;
        $this->code = $code;
        $this->message = $message;

        // если это пагинатор, вытаскиваем данные + meta + links
        if ($data instanceof LengthAwarePaginator) {
            $this->data = $data->items();
            $this->meta = [
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
            ];
            $this->links = [
                'first' => $data->url(1),
                'last' => $data->url($data->lastPage()),
                'prev' => $data->previousPageUrl(),
                'next' => $data->nextPageUrl(),
            ];
        } else {
            $this->data = $data;
        }
    }

    public static function success(mixed $data = null, string $message = 'OK', int $code = 200): self
    {
        return new self(true, $data, $message, $code);
    }

    public static function error(string $message, int $code = 400, mixed $data = null): self
    {
        return new self(false, $data, $message, $code);
    }

    public static function fieldError(string $field, string $message, int $code = 422): self
    {
        $result = new self(false, null, $message, $code);
        $result->errors = [$field => [$message]];

        return $result;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function isError(): bool
    {
        return ! $this->success;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getData(): mixed
    {
        return $this->data;
    }
}
