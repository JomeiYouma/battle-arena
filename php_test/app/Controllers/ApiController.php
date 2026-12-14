<?php
/**
 * APICONTROLLER - Wraps the legacy API for compatibility
 */

class ApiController extends Controller {
    
    /**
     * Include and run the legacy API
     */
    public function handle(): void {
        // Include the legacy API directly to avoid redirect issues
        require_once APP_ROOT . '/api.php';
        exit;
    }
}
