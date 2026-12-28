<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract\Tests;

use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Tds\Frontend\Contract\AbstractModule;
use Tds\Frontend\Contract\ApiDocSource;
use Tds\Frontend\Contract\MailTemplate;
use Tds\Frontend\Contract\MailTemplateSource;
use Tds\Frontend\Contract\ModuleException;
use Tds\Frontend\Contract\ModuleRegistry;
use Tds\Frontend\Contract\NotificationSource;
use Tds\Frontend\Contract\ScheduledJob;
use Tds\Frontend\Contract\ScheduledJobSource;
use Tds\Frontend\Contract\SetupStatusSource;
use Tds\Frontend\Contract\PermissionDef;
use Tds\Frontend\Contract\SiteKeyProtected;
use Tds\Frontend\Contract\UserContext;

/** A module with editable mails, one per id. */
final class FakeMailModule extends AbstractModule implements MailTemplateSource
{
    /** @param list<string> $templateIds */
    public function __construct(private readonly string $id, private readonly array $templateIds)
    {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function register(App $app): void
    {
    }

    public function mailTemplates(): array
    {
        return array_map(static fn (string $id): MailTemplate => new MailTemplate($id, 'Titel', '', 'Betreff', 'Text'), $this->templateIds);
    }
}

/** A test double module with configurable id/deps/permissions. */
final class FakeModule extends AbstractModule
{
    /** @var string[] $registered records the register() call order */
    public static array $registered = [];

    /**
     * @param string[]        $deps
     * @param PermissionDef[] $perms
     */
    public function __construct(
        private readonly string $id,
        private readonly array $deps = [],
        private readonly array $perms = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return string[] */
    public function dependsOn(): array
    {
        return $this->deps;
    }

    public function register(App $app): void
    {
        self::$registered[] = $this->id;
    }

    /** @return PermissionDef[] */
    public function permissions(): array
    {
        return $this->perms;
    }
}

/** A module that also contributes to the live notification feed. */
final class FakeNotifyingModule extends AbstractModule implements NotificationSource
{
    /** @param string[] $deps */
    public function __construct(
        private readonly string $id,
        private readonly array $deps = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return string[] */
    public function dependsOn(): array
    {
        return $this->deps;
    }

    public function register(App $app): void
    {
    }

    /** @return array{cursor: string, items: list<array<string,mixed>>} */
    public function notifications(UserContext $user, ?string $cursor): array
    {
        return ['cursor' => '1', 'items' => []];
    }
}

/** A module that mounts real routes and describes them for the API reference. */
final class FakeRoutingModule extends AbstractModule implements ApiDocSource
{
    /**
     * @param list<array{0: string, 1: string}>                 $routes  [method, pattern]
     * @param list<array<string, mixed>>                        $docs
     */
    public function __construct(
        private readonly string $id,
        private readonly array $routes = [],
        private readonly array $docs = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function register(App $app): void
    {
        foreach ($this->routes as [$method, $pattern]) {
            $app->map([$method], $pattern, static fn ($req, $res) => $res);
        }
    }

    /** @return list<array<string, mixed>> */
    public function apiDocs(): array
    {
        return $this->docs;
    }
}

/** A module that declares public site-read prefixes. */
final class FakeProtectedModule extends AbstractModule implements SiteKeyProtected
{
    /**
     * @param list<string> $prefixes
     * @param string[]     $deps
     */
    public function __construct(
        private readonly string $id,
        private readonly array $prefixes = [],
        private readonly array $deps = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return string[] */
    public function dependsOn(): array
    {
        return $this->deps;
    }

    public function register(App $app): void
    {
    }

    /** @return list<string> */
    public function siteKeyRoutes(): array
    {
        return $this->prefixes;
    }
}

final class ModuleRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        FakeModule::$registered = [];
    }

    public function testResolvesDependencyOrder(): void
    {
        $registry = new ModuleRegistry([
            new FakeModule('time-reports', ['time-tracker']),
            new FakeModule('time-tracker'),
        ]);

        self::assertSame(['time-tracker', 'time-reports'], $registry->order());
    }

    public function testRegisterAllRunsInDependencyOrder(): void
    {
        $registry = new ModuleRegistry([
            new FakeModule('b', ['a']),
            new FakeModule('a'),
        ]);
        $registry->registerAll($this->createStub(App::class));

        self::assertSame(['a', 'b'], FakeModule::$registered);
    }

    public function testRejectsDuplicateModuleId(): void
    {
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('Duplicate module id "a"');
        new ModuleRegistry([new FakeModule('a'), new FakeModule('a')]);
    }

    public function testRejectsMissingDependency(): void
    {
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('depends on "missing"');
        new ModuleRegistry([new FakeModule('a', ['missing'])]);
    }

    public function testRejectsDependencyCycle(): void
    {
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('Dependency cycle');
        new ModuleRegistry([new FakeModule('a', ['b']), new FakeModule('b', ['a'])]);
    }

    public function testMergesPermissionsAndRejectsConflicts(): void
    {
        $registry = new ModuleRegistry([
            new FakeModule('a', [], [new PermissionDef('time:read', 'Zeiten ansehen')]),
        ]);
        self::assertCount(1, $registry->permissions());

        $conflicting = new ModuleRegistry([
            new FakeModule('a', [], [new PermissionDef('x:read', 'A')]),
            new FakeModule('b', [], [new PermissionDef('x:read', 'B')]),
        ]);
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('Conflicting permission id "x:read"');
        $conflicting->permissions();
    }

    public function testCollectsNotificationSourcesInDependencyOrder(): void
    {
        $registry = new ModuleRegistry([
            new FakeNotifyingModule('late', ['plain']),
            new FakeModule('plain'),
            new FakeNotifyingModule('early'),
        ]);

        $ids = array_map(
            static fn (object $m): string => $m->id(), // @phpstan-ignore-line
            $registry->notificationSources(),
        );
        self::assertSame(['early', 'late'], $ids);
    }

    public function testCollectsScheduledJobsById(): void
    {
        $registry = new ModuleRegistry([new FakeModule('a'), new FakeJobModule('b', ['b:mail', 'b:clean'])]);
        self::assertSame(['b:mail', 'b:clean'], array_keys($registry->scheduledJobs()));
        self::assertSame('done', ($registry->scheduledJobs()['b:mail']->run)());
    }

    public function testRejectsAJobNamedAfterAnotherModule(): void
    {
        $this->expectException(ModuleException::class);
        (new ModuleRegistry([new FakeJobModule('b', ['a:mail'])]))->scheduledJobs();
    }

    public function testRejectsADuplicateJob(): void
    {
        $this->expectException(ModuleException::class);
        (new ModuleRegistry([new FakeJobModule('b', ['b:mail', 'b:mail'])]))->scheduledJobs();
    }

    public function testCollectsMailTemplatesById(): void
    {
        $registry = new ModuleRegistry([new FakeModule('a'), new FakeMailModule('b', ['b:new', 'b:reply'])]);
        self::assertSame(['b:new', 'b:reply'], array_keys($registry->mailTemplates()));
    }

    public function testRejectsAMailTemplateNamedAfterAnotherModule(): void
    {
        $this->expectException(ModuleException::class);
        (new ModuleRegistry([new FakeMailModule('b', ['a:new'])]))->mailTemplates();
    }

    public function testRejectsADuplicateMailTemplate(): void
    {
        $this->expectException(ModuleException::class);
        (new ModuleRegistry([new FakeMailModule('b', ['b:new', 'b:new'])]))->mailTemplates();
    }

    public function testCollectsSetupStatusSourcesInDependencyOrder(): void
    {
        $registry = new ModuleRegistry([
            new FakeSetupModule('late', ['plain']),
            new FakeModule('plain'),
            new FakeSetupModule('early'),
        ]);

        $ids = array_map(
            static fn (object $m): string => $m->id(), // @phpstan-ignore-line
            $registry->setupStatusSources(),
        );
        self::assertSame(['early', 'late'], $ids);
    }

    public function testAModuleWithoutTheCapabilityIsNotAnError(): void
    {
        // NotificationSource is optional — most modules never implement it, and
        // a registry of only such modules must simply contribute nothing.
        $registry = new ModuleRegistry([new FakeModule('a'), new FakeModule('b')]);
        self::assertSame([], $registry->notificationSources());
        self::assertSame([], $registry->apiDocSources());
        self::assertSame([], $registry->setupStatusSources());
    }

    public function testCollectsApiDocSourcesInDependencyOrder(): void
    {
        $registry = new ModuleRegistry([
            new FakeRoutingModule('late'),
            new FakeModule('plain'),
            new FakeRoutingModule('early'),
        ]);

        $ids = array_map(
            static fn (object $m): string => $m->id(), // @phpstan-ignore-line
            $registry->apiDocSources(),
        );
        // FakeRoutingModule declares no deps, so order is registration order.
        self::assertSame(['late', 'early'], $ids);
    }

    public function testRecordsWhichModuleMountedWhichRoute(): void
    {
        // The whole point: after composition the collector is one flat list. If
        // ownership is not captured here it cannot be recovered, and the API
        // reference has to guess from the path — which puts every module's
        // /admin/* routes in one bucket.
        $app = AppFactory::create();
        $app->get('/base-route', static fn ($req, $res) => $res);

        $registry = new ModuleRegistry([
            new FakeRoutingModule('tickets', [['GET', '/tickets'], ['POST', '/tickets']]),
            new FakeRoutingModule('blog-cms', [['GET', '/admin/blog-cms/posts']]),
        ]);
        $registry->registerAll($app);

        self::assertSame([
            'GET /tickets' => 'tickets',
            'POST /tickets' => 'tickets',
            'GET /admin/blog-cms/posts' => 'blog-cms',
        ], $registry->routeOwners());
    }

    public function testBaseRoutesHaveNoOwner(): void
    {
        // Routes the base mounted itself — before or after composition — must
        // not be attributed to whichever module happened to register next.
        $app = AppFactory::create();
        $app->get('/wiki.json', static fn ($req, $res) => $res);

        $registry = new ModuleRegistry([new FakeRoutingModule('a', [['GET', '/a']])]);
        $registry->registerAll($app);

        self::assertArrayNotHasKey('GET /wiki.json', $registry->routeOwners());
        self::assertSame(['GET /a' => 'a'], $registry->routeOwners());
    }

    public function testRouteOwnersIsEmptyBeforeRegistration(): void
    {
        $registry = new ModuleRegistry([new FakeRoutingModule('a', [['GET', '/a']])]);
        self::assertSame([], $registry->routeOwners());
    }

    public function testMergesSiteKeyRoutesInDependencyOrderAndDeduplicates(): void
    {
        $registry = new ModuleRegistry([
            new FakeProtectedModule('b', ['/content/landing', '/content/blog'], ['a']),
            new FakeProtectedModule('a', ['/content/blog']),
            new FakeModule('c'),
        ]);

        // 'a' first (b depends on it); '/content/blog' appears once, claimed by
        // whichever module declared it first in load order.
        self::assertSame(
            ['/content/blog', '/content/landing'],
            $registry->siteKeyRoutes(),
        );
    }

    public function testSiteKeyRoutesIsEmptyWithoutTheCapability(): void
    {
        $registry = new ModuleRegistry([new FakeModule('a'), new FakeModule('b')]);
        self::assertSame([], $registry->siteKeyRoutes());
    }

    public function testNormalizesATrailingSlashInASiteKeyPrefix(): void
    {
        // '/tools/catalog/' and '/tools/catalog' must not count as two prefixes:
        // the middleware matches by prefix, so the trailing slash changes
        // nothing about what is protected and everything about the dedup.
        $registry = new ModuleRegistry([
            new FakeProtectedModule('a', ['/tools/catalog/']),
            new FakeProtectedModule('b', ['/tools/catalog']),
        ]);
        self::assertSame(['/tools/catalog'], $registry->siteKeyRoutes());
    }

    public function testRejectsARelativeSiteKeyPrefix(): void
    {
        // A relative prefix matches no request path, so the route would be
        // served unprotected and look deliberate. Fail loudly instead.
        $registry = new ModuleRegistry([new FakeProtectedModule('a', ['content/blog'])]);
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('absolute path');
        $registry->siteKeyRoutes();
    }

    public function testRejectsAnAdminSiteKeyPrefix(): void
    {
        // A site key is a machine credential for public content. Letting one
        // cover an admin route would turn a CI secret into panel access.
        $registry = new ModuleRegistry([new FakeProtectedModule('a', ['/admin/tools'])]);
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('never by a site key');
        $registry->siteKeyRoutes();
    }
}

final class FakeJobModule extends AbstractModule implements ScheduledJobSource
{
    /** @param list<string> $jobs */
    public function __construct(private readonly string $id, private readonly array $jobs)
    {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function register(App $app): void
    {
    }

    public function scheduledJobs(): array
    {
        return array_map(
            static fn (string $id): ScheduledJob => new ScheduledJob($id, $id, '', '* * * * *', static fn (): string => 'done'),
            $this->jobs,
        );
    }
}

final class FakeSetupModule extends AbstractModule implements SetupStatusSource
{
    /** @param string[] $deps */
    public function __construct(
        private readonly string $id,
        private readonly array $deps = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return string[] */
    public function dependsOn(): array
    {
        return $this->deps;
    }

    public function register(App $app): void
    {
    }

    public function setupItems(UserContext $user): array
    {
        return [];
    }
}
