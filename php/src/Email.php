<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/**
 * A transactional email a module hands to the core {@see Mailer}. The core owns
 * the actual SMTP transport + the From identity; a module only describes the
 * message (recipient + content), so email config lives in ONE place (the base),
 * never per-extension.
 *
 * `htmlBody` is a fragment: the core puts the brand frame (logo, footer) around
 * it. A body that starts with a doctype is a finished document and stays as it is.
 */
final class Email
{
    /**
     * @param string                    $toEmail        recipient address
     * @param string                    $toName         recipient display name ('' if none)
     * @param string                    $subject        subject line
     * @param string                    $htmlBody       HTML body
     * @param string|null               $textBody       optional plain-text alternative
     * @param string|null               $replyTo        optional Reply-To (e.g. a ticket inbox)
     * @param string|null               $templateId     set by {@see fromTemplate()}
     * @param array<string,scalar|null> $templateValues set by {@see fromTemplate()}
     * @param string                    $lang           language of the content, `de` or `en`
     */
    public function __construct(
        public readonly string $toEmail,
        public readonly string $toName,
        public readonly string $subject,
        public readonly string $htmlBody,
        public readonly ?string $textBody = null,
        public readonly ?string $replyTo = null,
        public readonly ?string $templateId = null,
        public readonly array $templateValues = [],
        public readonly string $lang = 'de',
    ) {
    }

    /**
     * A mail with an editable text. It carries the default wording, so it can be
     * sent as it is; the core's mailer renders it again when the text was changed.
     *
     * @param array<string,scalar|null> $values raw values, not escaped
     */
    public static function fromTemplate(
        MailTemplate $template,
        string $toEmail,
        string $toName,
        array $values,
        ?string $replyTo = null,
    ): self {
        $mail = MailTemplateRenderer::render($template, $values);
        return new self(
            $toEmail,
            $toName,
            $mail['subject'],
            $mail['html'],
            $mail['text'],
            $replyTo,
            $template->id,
            $values,
            $template->lang,
        );
    }
}
