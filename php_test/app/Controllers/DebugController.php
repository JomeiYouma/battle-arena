<?php
/**
 * DEBUGCONTROLLER - Debug tools (local only)
 */

class DebugController extends Controller {
    
    /**
     * Main debug page
     */
    public function index(): void {
        // Temporary redirect to the legacy page
        header('Location: /nodeTest2/mood-checker/php_test/pages/debug/debug.php');
        exit;
    }
}
