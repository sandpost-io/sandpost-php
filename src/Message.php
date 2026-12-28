<?php

declare(strict_types=1);

namespace Sandpost;

use DateTimeImmutable;

/**
 * A captured email, parsed.
 */
final readonly class Message
{
    /**
     * @param list<Address>    $to
     * @param list<Address>    $cc
     * @param list<string>     $bcc          envelope recipients in neither To nor Cc
     * @param list<Address>    $replyTo
     * @param list<string>     $envelopeTo
     * @param list<Link>       $links        HTML links first, with their text
     * @param list<string>     $codes        likely one-time codes: a guess
     * @param list<Attachment> $attachments
     */
    public function __construct(
        public string $id,
        public string $sandboxId,
        /** `parsed`, or `failed` if it could not be read as email; the raw source still can. */
        public string $status,
        public ?string $subject,
        public ?Address $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public array $replyTo,
        public string $envelopeFrom,
        public array $envelopeTo,
        public ?string $text,
        public ?string $html,
        public array $links,
        public array $codes,
        public array $attachments,
        public DateTimeImmutable $receivedAt,
        public ?DateTimeImmutable $sentAt,
        public DateTimeImmutable $expiresAt,
        public int $size,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $addresses = static fn (array $list): array => array_map(Address::fromArray(...), $list);

        return new self(
            id: $data['id'],
            sandboxId: $data['sandbox_id'],
            status: $data['status'],
            subject: $data['subject'],
            from: isset($data['from']) ? Address::fromArray($data['from']) : null,
            to: $addresses($data['to']),
            cc: $addresses($data['cc']),
            bcc: $data['bcc'],
            replyTo: $addresses($data['reply_to']),
            envelopeFrom: $data['envelope']['from'],
            envelopeTo: $data['envelope']['to'],
            text: $data['text'],
            html: $data['html'],
            links: array_map(Link::fromArray(...), $data['links']),
            codes: $data['codes'],
            attachments: array_map(Attachment::fromArray(...), $data['attachments']),
            receivedAt: new DateTimeImmutable($data['received_at']),
            sentAt: isset($data['sent_at']) ? new DateTimeImmutable($data['sent_at']) : null,
            expiresAt: new DateTimeImmutable($data['expires_at']),
            size: $data['size'],
        );
    }

    /**
     * The first link whose address or text contains `$needle`, ignoring
     * case, or the first link of all when `$needle` is null.
     */
    public function link(?string $needle = null): ?Link
    {
        foreach ($this->links as $link) {
            if ($needle === null
                || stripos($link->href, $needle) !== false
                || ($link->text !== null && stripos($link->text, $needle) !== false)) {
                return $link;
            }
        }

        return null;
    }

    /** The first likely one-time code, if any. */
    public function code(): ?string
    {
        return $this->codes[0] ?? null;
    }
}
