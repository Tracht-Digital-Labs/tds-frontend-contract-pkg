<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/** One `{{name}}` a {@see MailTemplate} offers, as the panel's editor shows it. */
final class MailPlaceholder
{
    /**
     * @param string      $name       `[a-z][a-z0-9_]*`, written `{{name}}` in the text
     * @param string      $label      German, what it becomes ("Name des Absenders")
     * @param string      $sample     example value for the preview and the test mail
     * @param string|null $requiredIn `subject` or `body`: the part that must keep it, null when it is optional
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $sample,
        public readonly ?string $requiredIn = null,
    ) {
    }
}
