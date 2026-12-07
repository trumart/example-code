<?php

declare(strict_types=1);

namespace App\DTO\Max;

/**
 * Кнопка inline-клавиатуры MAX.
 *
 * `link` открывает адрес, `callback` присылает боту событие
 * `message_callback` с `payload` кнопки, `request_contact` просит
 * пользователя поделиться контактом — боту приходит сообщение с вложением
 * `contact` (dev.max.ru, «Клавиатура»).
 */
final readonly class MaxKeyboardButtonData
{
    public const TYPE_LINK = 'link';

    public const TYPE_CALLBACK = 'callback';

    public const TYPE_REQUEST_CONTACT = 'request_contact';

    /** MAX обрезает подпись кнопки; длиннее — не помещается в строку. */
    private const TEXT_LIMIT = 64;

    /** @param  self::TYPE_*  $type */
    private function __construct(
        public string $type,
        public string $text,
        public string $value,
    ) {}

    public static function link(string $text, string $url): self
    {
        return new self(self::TYPE_LINK, $text, $url);
    }

    public static function callback(string $text, string $payload): self
    {
        return new self(self::TYPE_CALLBACK, $text, $payload);
    }

    public static function requestContact(string $text): self
    {
        return new self(self::TYPE_REQUEST_CONTACT, $text, '');
    }

    /** @return array{type:string, text:string, url?:string, payload?:string} */
    public function toPayload(): array
    {
        if ($this->type === self::TYPE_REQUEST_CONTACT) {
            return ['type' => $this->type, 'text' => mb_substr($this->text, 0, self::TEXT_LIMIT)];
        }

        $key = $this->type === self::TYPE_LINK ? 'url' : 'payload';

        return ['type' => $this->type, 'text' => mb_substr($this->text, 0, self::TEXT_LIMIT), $key => $this->value];
    }
}
