<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;
use Tds\Frontend\Contract\MailTemplateRenderer;

/** What an edited text and a visitor's input can and cannot do to a mail. */
final class MailTemplateRendererTest extends TestCase
{
    private static function template(string $body, string $button = 'Öffnen'): MailTemplate
    {
        return new MailTemplate(
            'demo:mail',
            'Demo',
            '',
            'Anfrage von {{name}}',
            $body,
            [new MailPlaceholder('name', 'Name', 'Erika')],
            button: $button,
            buttonPlaceholder: 'link',
        );
    }

    /** @param array<string,string> $values */
    private static function html(string $body, array $values = []): string
    {
        return MailTemplateRenderer::render(self::template($body), $values)['html'];
    }

    public function testAValueCannotAddMarkupOrPlaceholders(): void
    {
        $mail = MailTemplateRenderer::render(
            self::template('{{name}} schreibt: {{message}}'),
            ['name' => '<script>x</script>', 'message' => '{{link}} **fett** [Klick](https://evil.example)', 'link' => 'https://tds.example/geheim'],
        );
        self::assertStringNotContainsString('<script>', $mail['html']);
        self::assertStringNotContainsString('<strong>', $mail['html']);
        self::assertStringNotContainsString('href="https://evil.example', $mail['html']);
        self::assertStringContainsString('{{link}} **fett**', $mail['html']);
        self::assertSame(1, substr_count($mail['html'], 'https://tds.example/geheim'), 'only the button');
    }

    public function testAValueCannotBreakTheSubjectLine(): void
    {
        $mail = MailTemplateRenderer::render(self::template('x'), ['name' => "Erika\r\nBcc: alle@example.de"]);
        self::assertSame('Anfrage von Erika Bcc: alle@example.de', $mail['subject']);
    }

    public function testEditorsHtmlStaysText(): void
    {
        self::assertStringContainsString('&lt;img src=x&gt;', self::html('<img src=x>'));
    }

    public function testMarkup(): void
    {
        $html = self::html("Erster Absatz\nzweite Zeile\n\n> **Name:** {{name}}\n\n[Seite](https://tds.example/a)", ['name' => 'Erika']);
        self::assertSame(2, substr_count($html, '<p '));
        self::assertStringContainsString('Erster Absatz<br>zweite Zeile', $html);
        self::assertStringContainsString('<strong>Name:</strong> Erika', $html);
        self::assertStringContainsString('<table', $html);
        self::assertStringContainsString('href="https://tds.example/a"', $html);
    }

    public function testALineWithoutAnyValueIsLeftOut(): void
    {
        $mail = MailTemplateRenderer::render(self::template("> Name: {{name}}\n> Firma: {{company}}\n\nEnde"), ['name' => 'Erika', 'company' => '']);
        self::assertStringNotContainsString('Firma', $mail['html'] . $mail['text']);
        self::assertStringContainsString('Name: Erika', $mail['text']);
    }

    public function testTheButtonSurvivesEveryText(): void
    {
        $values = ['link' => 'https://tds.example/r?a=1&b=2'];
        $edited = MailTemplateRenderer::render(self::template('Text'), $values, ['body' => 'Anderer Text', 'button' => '']);
        self::assertStringContainsString('href="https://tds.example/r?a=1&amp;b=2"', $edited['html']);
        self::assertStringContainsString('Öffnen: https://tds.example/r?a=1&b=2', $edited['text']);

        $placed = self::html("Davor\n\n{{button}}\n\nDanach", $values);
        self::assertSame(1, substr_count($placed, '<a '));
        self::assertLessThan(strpos($placed, 'Danach'), strpos($placed, '<a '));
    }

    /** @return array<string,array{string,bool}> */
    public static function urls(): array
    {
        return [
            'https' => ['https://tds.example/a', true],
            'mail address' => ['mailto:info@tds.example', true],
            'local development' => ['http://localhost:4321/r', true],
            'plain http' => ['http://tds.example', false],
            'script' => ['javascript:alert(1)', false],
            'data' => ['data:text/html,x', false],
            'a second line' => ["https://tds.example\nhttps://evil.example", false],
            'no address' => ['', false],
        ];
    }

    #[DataProvider('urls')]
    public function testLinksOnlyToSafeAddresses(string $url, bool $safe): void
    {
        self::assertSame($safe, MailTemplateRenderer::isSafeUrl($url));
        self::assertSame($safe, str_contains(self::html('Text', ['link' => $url]), '<a '));
    }

    public function testAnEmailFromATemplateCarriesWhatTheCoreNeedsToRenderItAgain(): void
    {
        $email = Email::fromTemplate(self::template('Hallo {{name}}'), 'a@example.de', 'A', ['name' => 'Erika'], 'b@example.de');
        self::assertSame('demo:mail', $email->templateId);
        self::assertSame(['name' => 'Erika'], $email->templateValues);
        self::assertSame('Anfrage von Erika', $email->subject);
        self::assertStringContainsString('Hallo Erika', (string) $email->textBody);
        self::assertSame('b@example.de', $email->replyTo);
    }
}
