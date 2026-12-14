<?php
/**
 * VIEW - View rendering with layouts
 */

class View {
    private string $viewsPath;
    private string $layoutsPath;
    private array $globalData = [];
    
    public function __construct() {
        $this->viewsPath = dirname(__DIR__) . '/views';
        $this->layoutsPath = $this->viewsPath . '/layouts';
    }
    
    /**
     * Set global data available to every view
     */
    public function setGlobal(string $key, $value): void {
        $this->globalData[$key] = $value;
    }
    
    /**
     * Render a view
     * 
     * @param string $viewName View name (e.g. 'account/index')
     * @param array $data Data passed to the view
     * @param string|null $layout Layout name (null = no layout)
     */
    public function render(string $viewName, array $data = [], ?string $layout = 'main'): void {
        // Merge global and local data
        $data = array_merge($this->globalData, $data);
        
        // Render the view content
        $content = $this->renderView($viewName, $data);
        
        if ($layout !== null) {
            // Inject the content into the layout
            $data['content'] = $content;
            echo $this->renderView('layouts/' . $layout, $data);
        } else {
            echo $content;
        }
    }
    
    /**
     * Render a view and return the HTML
     */
    private function renderView(string $viewName, array $data): string {
        $viewFile = $this->viewsPath . '/' . $viewName . '.php';
        
        if (!file_exists($viewFile)) {
            throw new Exception("View not found: {$viewName} ({$viewFile})");
        }
        
        // Expose data as local variables
        extract($data);
        
        // Capture output
        ob_start();
        require $viewFile;
        return ob_get_clean();
    }
    
    /**
     * Include a partial view
     */
    public function partial(string $partialName, array $data = []): string {
        return $this->renderView('partials/' . $partialName, $data);
    }
    
    /**
     * Escape a string for HTML output
     */
    public static function e(?string $string): string {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Asset URL helper (CSS, JS, images)
     */
    public static function asset(string $path): string {
        return '/nodeTest2/mood-checker/php_test/public/' . ltrim($path, '/');
    }
    
    /**
     * URL helper for MVC routes
     */
    public static function url(string $path): string {
        return '/nodeTest2/mood-checker/php_test/app/' . ltrim($path, '/');
    }
    
    /**
     * Helper for plain relative URLs
     */
    public static function basePath(): string {
        return '/nodeTest2/mood-checker/php_test';
    }
}
