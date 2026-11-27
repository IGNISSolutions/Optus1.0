# Tests

Tests de PHPUnit con **sqlite en memoria**: no necesitan Docker, MySQL ni `.env`,
y no mandan mails (un `EmailService` falso registra a quién se le habría
enviado, ver `Support/FakeEmailService.php`).

PHPUnit **no** se agrega a `composer.json` (no se tocan las dependencias de
producción): se usa el `.phar`.

```sh
composer install                      # dependencias de la app (vendor/)
curl -L https://phar.phpunit.de/phpunit-9.6.phar -o tests/phpunit.phar
php tests/phpunit.phar -c tests/phpunit.xml
```

Requisitos: PHP 7.3+ con `pdo_sqlite` (PHPUnit 9). Se corrieron con PHP 8.0; producción es PHP 7.2, así que el código de `app/` se verifica además con PHPCompatibility (`--runtime-set testVersion 7.2`).

- `Support/Schema.php` arma las tablas a partir de los modelos (`$fillable`,
  `$dates`); si un test nuevo necesita una columna o tabla que los modelos no
  declaran, agregala en `EXTRA_COLUMNS`.
- `Support/TestCase.php` registra un `Slim\App` en `App\Kernel\Kernel` con
  `db`, `view` (falsa) y las rutas, así que `user()`, `isAdmin()`,
  `dependency()` y `route()` funcionan; `actingAs($user, 'supervisor')` inicia sesión.
