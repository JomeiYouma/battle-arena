<?php
/**
 * CONTROLLER - Base class for all controllers
 */

abstract class Controller {
    protected View $view;
    protected array $params = [];
    
    public function __construct() {
        $this->view = new View();
    }
    
    /**
     * Set route parameters
     */
    public function setParams(array $params): void {
        $this->params = $params;
    }
    
    /**
     * Render a view with data
     */
    protected function render(string $viewName, array $data = [], ?string $layout = 'main'): void {
        $this->view->render($viewName, $data, $layout);
    }
    
    /**
     * Render a partial view without layout
     */
    protected function renderPartial(string $viewName, array $data = []): void {
        $this->view->render($viewName, $data, null);
    }
    
    /**
     * HTTP redirect
     */
    protected function redirect(string $url, int $statusCode = 302): void {
        // Prefix the base path when the URL starts with /
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            $url = '/nodeTest2/mood-checker/php_test/app' . $url;
        }
        header('Location: ' . $url, true, $statusCode);
        exit;
    }
    
    /**
     * JSON response
     */
    protected function json(array $data, int $statusCode = 200): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }
    
    /**
     * Require a logged-in user, otherwise redirect
     */
    protected function requireAuth(string $redirectTo = '/login'): void {
        if (!User::isLoggedIn()) {
            $this->redirect($redirectTo);
        }
    }
    
    /**
     * Is the user an admin?
     */
    protected function requireAdmin(string $redirectTo = '/'): void {
        if (!User::isLoggedIn() || !User::isAdmin()) {
            $this->redirect($redirectTo);
        }
    }
    
    /**
     * Read a POST parameter
     */
    protected function post(string $key, $default = null) {
        return $_POST[$key] ?? $default;
    }
    
    /**
     * Read a GET parameter
     */
    protected function get(string $key, $default = null) {
        return $_GET[$key] ?? $default;
    }
    
    /**
     * Read the JSON request body
     */
    protected function getJsonBody(): ?array {
        $input = file_get_contents('php://input');
        return json_decode($input, true);
    }
    
    /**
     * Is this a POST request?
     */
    protected function isPost(): bool {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }
    
    /**
     * Is this an AJAX request?
     */
    protected function isAjax(): bool {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) 
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
    
    /**
     * Set a flash message in the session
     */
    protected function flash(string $type, string $message): void {
        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message
        ];
    }
    
    /**
     * Read and consume the flash message
     */
    protected function getFlash(): ?array {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }
}
