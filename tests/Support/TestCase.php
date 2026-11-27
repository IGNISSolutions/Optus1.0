<?php

namespace Tests\Support;

use App\Kernel\Kernel;
use App\Services\EmailService;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Slim\App;

abstract class TestCase extends BaseTestCase
{
    /** @var Capsule */
    protected $capsule;

    /** @var App */
    protected $app;

    protected function setUp(): void
    {
        parent::setUp();

        $this->capsule = new Capsule;
        $this->capsule->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $this->capsule->setAsGlobal();
        $this->capsule->bootEloquent();

        // Funciones de MySQL que usa el código y sqlite no trae.
        $pdo = $this->capsule->getConnection()->getPdo();
        $pdo->sqliteCreateFunction('FIND_IN_SET', function ($needle, $haystack) {
            $position = array_search((string) $needle, explode(',', (string) $haystack), true);
            return $position === false ? 0 : $position + 1;
        }, 2);

        Schema::create($this->capsule);

        $this->app = new App(['settings' => ['displayErrorDetails' => true]]);
        $container = $this->app->getContainer();
        $capsule = $this->capsule;
        $container['db'] = function () use ($capsule) {
            return $capsule;
        };
        $container['view'] = function () {
            return new FakeView();
        };
        $container['lang'] = function () {
            return [];
        };

        // config('app.*') sin .env: se carga config/app.php tal cual (env() devuelve null).
        $config = new \ReflectionProperty(Kernel::class, 'config');
        $config->setAccessible(true);
        $config->setValue(null, require __DIR__ . '/../../config/app.php');

        $property = new \ReflectionProperty(Kernel::class, 'app');
        $property->setAccessible(true);
        $property->setValue(null, $this->app);

        // Rutas con nombre (route() las usa al armar steps/breadcrumbs).
        require __DIR__ . '/../../routes/web.php';

        // validator() de app/Kernel/Helper.php, igual que en Kernel::boot().
        $container->register(new \App\Providers\TranslationServiceProvider());
        require __DIR__ . '/../../app/Dependency/Validator.php';

        $_SESSION = [];
        EmailService::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    /** Inicia sesión como $user (lo que lee user() / isAdmin() de app/Kernel/Helper.php). */
    protected function actingAs($user, $typeCode = 'customer')
    {
        $user->token = 'token-' . $user->id;
        $user->save();

        $_SESSION = [
            'token' => $user->token,
            'type' => $typeCode,
            'lang' => 'es',
            'permissions' => [],
        ];
    }

    protected function controller($class)
    {
        return new $class($this->app->getContainer());
    }

    protected function jsonOf($response)
    {
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $this->assertIsArray($data, 'Respuesta no JSON: ' . substr($body, 0, 500));
        return $data;
    }
}
