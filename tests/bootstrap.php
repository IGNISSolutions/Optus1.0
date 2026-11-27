<?php

/*
 * Bootstrap de PHPUnit: sqlite en memoria, sin .env, sin SMTP, sin Docker.
 *
 * - Declara un EmailService falso antes del autoloader (ver tests/Support/FakeEmailService.php).
 * - Arma un Slim\App con 'db' (Capsule sqlite), 'view' (falsa) y 'lang', y lo
 *   registra en App\Kernel\Kernel para que funcionen dependency(), user(), etc.
 */

require __DIR__ . '/Support/FakeEmailService.php';
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Support/FakeView.php';
require __DIR__ . '/Support/Schema.php';
require __DIR__ . '/Support/TestCase.php';
require __DIR__ . '/Support/ConUsuarioBorradoTestCase.php';

date_default_timezone_set('America/Argentina/Buenos_Aires');
