<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/**
 * Optional {@see Module} capability: the automatic mails whose wording can be
 * changed in the panel (Einstellungen → E-Mail-Vorlagen).
 *
 * A module lists its templates here and sends each with
 * {@see Email::fromTemplate()}. It never asks whether a text was changed: the
 * base's {@see Mailer} replaces the default with the stored text.
 */
interface MailTemplateSource
{
    /**
     * Cheap and pure: no queries, no container lookups.
     *
     * @return list<MailTemplate>
     */
    public function mailTemplates(): array;
}
