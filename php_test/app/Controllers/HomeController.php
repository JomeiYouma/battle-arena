<?php
/**
 * HOMECONTROLLER - Home page and main menu
 */

class HomeController extends Controller {
    
    /**
     * Home page
     */
    public function index(): void {
        // Handle the mode choice (POST)
        if ($this->isPost()) {
            $mode = $this->post('mode');
            
            if ($mode === 'single') {
                $this->redirect('/game/single');
            } elseif ($mode === 'multi') {
                $this->redirect('/game/multiplayer');
            }
        }
        
        // Handle logout / new game
        if ($this->post('logout') || $this->post('new_game')) {
            // Keep login data
            $userId = $_SESSION['user_id'] ?? null;
            $username = $_SESSION['username'] ?? null;
            
            // Clear combat data
            unset($_SESSION['combat']);
            unset($_SESSION['hero_img']);
            unset($_SESSION['enemy_img']);
            unset($_SESSION['hero_id']);
            unset($_SESSION['enemy_id']);
            unset($_SESSION['combat_recorded']);
            
            // Restore login data
            if ($userId !== null) {
                $_SESSION['user_id'] = $userId;
                $_SESSION['username'] = $username;
            }
        }
        
        $data = [
            'pageTitle' => 'Horus Battle Arena',
            'extraCss' => [],
            'isLocalhost' => (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false 
                           || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false)
        ];
        
        // Use the 'home' layout (no footer)
        $this->view->render('home/index', $data, 'home');
    }
}
