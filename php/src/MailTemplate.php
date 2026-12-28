<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/**
 * An automatic mail whose wording can be changed in the panel: the default text
 * and the placeholders it may use. Send it with {@see Email::fromTemplate()}.
 *
 * The syntax of `body` is described in {@see MailTemplateRenderer}.
 */
final class MailTemplate
{
    /**
     * @param string                $id                `"<module-id>:<key>"`, STABLE: changed texts are stored by it
     * @param string                $title             German, names the mail ("Neue Kontaktanfrage")
     * @param string                $description       German: when it goes out, and to whom
     * @param list<MailPlaceholder> $placeholders
     * @param string                $heading           '' for a mail without a heading
     * @param string                $button            button label, '' for a mail without a button
     * @param string                $buttonPlaceholder the value that holds the button's address; it is
     *                                                 always rendered, so an edited text cannot lose it
     * @param string                $lang              `de` or `en`
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $description,
        public readonly string $subject,
        public readonly string $body,
        public readonly array $placeholders = [],
        public readonly string $heading = '',
        public readonly string $button = '',
        public readonly string $buttonPlaceholder = '',
        public readonly string $lang = 'de',
    ) {
    }

    /** @return array{subject:string,heading:string,body:string,button:string} the parts that can be edited */
    public function defaults(): array
    {
        return [
            'subject' => $this->subject,
            'heading' => $this->heading,
            'body' => $this->body,
            'button' => $this->button,
        ];
    }

    /** @return array<string,string> placeholder name => example value */
    public function samples(): array
    {
        return array_column(
            array_map(static fn (MailPlaceholder $p): array => [$p->name, $p->sample], $this->placeholders),
            1,
            0,
        );
    }
}
