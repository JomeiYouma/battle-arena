<?php
/**
 * FRONT CONTROLLER - Single entry point of the MVC application.
 * Every request is routed here by .htaccess
 */

define('APP_ROOT', dirname(__DIR__));

// Autoloader and path constants
require_once APP_ROOT . '/includes/autoload.php';

// Core MVC classes
require_once CORE_PATH . '/Router.php';
require_once CORE_PATH . '/Controller.php';
require_once CORE_PATH . '/View.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Base path of the app on the server
$router = new Router('/nodeTest2/mood-checker/php_test/app');

$router->loadRoutes(APP_ROOT . '/config/routes.php');

$requestMethod = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];

// Strip the base path from the URI
$basePath = '/nodeTest2/mood-checker/php_test/app';
if (strpos($requestUri, $basePath) === 0) {
    $requestUri = substr($requestUri, strlen($basePath));
}
if (empty($requestUri)) {
    $requestUri = '/';
}

$match = $router->resolve($requestMethod, $requestUri);

if ($match === null) {
    // No matching route: 404
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><title>404 - Page non trouvée</title>';
    echo '<link rel="stylesheet" href="/nodeTest2/mood-checker/php_test/public/css/style.css"></head>';
    echo '<body><h1>404 - Page non trouvée</h1>';
    echo '<p>La page demandée n\'existe pas.</p>';
    echo '<p>URI: ' . htmlspecialchars($_SERVER['REQUEST_URI']) . '</p>';
    echo '<a href="/nodeTest2/mood-checker/php_test/app/">Retour à l\'accueil</a></body></html>';
    exit;
}

$controllerName = $match['controller'];
$actionName = $match['action'];
$params = $match['params'];

$controllerFile = APP_ROOT . '/app/Controllers/' . $controllerName . '.php';

if (!file_exists($controllerFile)) {
    throw new Exception("Controller not found: {$controllerName}");
}

require_once $controllerFile;

if (!class_exists($controllerName)) {
    throw new Exception("Controller class not found: {$controllerName}");
}

$controller = new $controllerName();
$controller->setParams($params);

if (!method_exists($controller, $actionName)) {
    throw new Exception("Action not found: {$controllerName}::{$actionName}");
}

$controller->$actionName();
