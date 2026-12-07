<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications\Templates;

use App\Support\Mail\EmailTemplateRenderer;

/**
 * Сборка текста уведомления MAX из переменных писем: те же значения, что в
 * письме, — суммы и даты в мессенджере и в почте не разойдутся.
 *
 * @phpstan-import-type TemplateValues from EmailTemplateRenderer
 */
final class MaxMessageText
{
    /** Лимит MAX на текст сообщения. */
    private const TEXT_LIMIT = 4000;

    /**
     * Строковая переменная письма; списки и отсутствующие — пустая строка.
     *
     * @param  TemplateValues  $values
     */
    public static function value(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Строки сообщения без пустых, не длиннее лимита MAX.
     *
     * @param  list<string>  $lines
     */
    public static function join(array $lines): string
    {
        $text = implode("\n", array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== '')));

        return mb_substr($text, 0, self::TEXT_LIMIT);
    }
}
