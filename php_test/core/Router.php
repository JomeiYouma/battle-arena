<?php
/**
 * ROUTER - Minimal router for the MVC application
 */

class Router {
    private array $routes = [];
    private string $basePath = '';
    
    public function __construct(string $basePath = '') {
        $this->basePath = rtrim($basePath, '/');
    }
    
    /**
     * Load routes from a config file
     */
    public function loadRoutes(string $routesFile): void {
        if (file_exists($routesFile)) {
            $routes = require $routesFile;
            $this->routes = $routes;
        }
    }
    
    /**
     * Register a route manually
     */
    public function add(string $method, string $path, string $controller, string $action): void {
        $key = strtoupper($method) . ' ' . $path;
        $this->routes[$key] = [$controller, $action];
    }
    
    /**
     * Resolve the current request
     * @return array|null [controllerClass, method, params] or null if not found
     */
    public function resolve(string $requestMethod, string $requestUri): ?array {
        $uri = parse_url($requestUri, PHP_URL_PATH);
        
        // Strip the base path if present
        if ($this->basePath && strpos($uri, $this->basePath) === 0) {
            $uri = substr($uri, strlen($this->basePath));
        }
        
        $uri = '/' . trim($uri, '/');
        if ($uri === '/') {
            $uri = '/';
        }
        
        $method = strtoupper($requestMethod);
        
        // Exact match first
        $routeKey = $method . ' ' . $uri;
        if (isset($this->routes[$routeKey])) {
            return [
                'controller' => $this->routes[$routeKey][0],
                'action' => $this->routes[$routeKey][1],
                'params' => []
            ];
        }
        
        // Then routes with parameters (e.g. /user/{id})
        foreach ($this->routes as $route => $handler) {
            list($routeMethod, $routePath) = explode(' ', $route, 2);
            
            if ($routeMethod !== $method) {
                continue;
            }
            
            // Turn {param} into a named regex group
            $pattern = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $routePath);
            $pattern = '#^' . $pattern . '$#';
            
            if (preg_match($pattern, $uri, $matches)) {
                // Keep only named parameters
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                
                return [
                    'controller' => $handler[0],
                    'action' => $handler[1],
                    'params' => $params
                ];
            }
        }
        
        return null;
    }
    
    /**
     * Build a URL from a route name
     */
    public function url(string $path, array $params = []): string {
        $url = $this->basePath . $path;
        
        // Substitute parameters
        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', $value, $url);
        }
        
        return $url;
    }
    
    /**
     * All registered routes
     */
    public function getRoutes(): array {
        return $this->routes;
    }
}
