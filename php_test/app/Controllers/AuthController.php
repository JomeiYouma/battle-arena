<?php
/**
 * AUTHCONTROLLER - Authentication (login, register, logout)
 */

class AuthController extends Controller {
    
    /**
     * Show the login form
     */
    public function showLogin(): void {
        // Redirect if already logged in
        if (User::isLoggedIn()) {
            $this->redirect('/account');
        }
        
        $data = [
            'pageTitle' => 'Connexion - Horus Battle Arena',
            'extraCss' => ['auth'],
            'showUserBadge' => false,
            'showMainTitle' => true,
            'error' => '',
            'success' => $this->get('registered', false),
            'email' => ''
        ];
        
        $this->render('auth/login', $data);
    }
    
    /**
     * Handle login
     */
    public function login(): void {
        // Redirect if already logged in
        if (User::isLoggedIn()) {
            $this->redirect('/account');
        }
        
        $email = trim($this->post('email', ''));
        $password = $this->post('password', '');
        $error = '';
        
        if ($email && $password) {
            $user = new User();
            $result = $user->login($email, $password);
            
            if ($result['success']) {
                $this->redirect('/');
            } else {
                $error = $result['error'];
            }
        } else {
            $error = 'Veuillez remplir tous les champs';
        }
        
        $data = [
            'pageTitle' => 'Connexion - Horus Battle Arena',
            'extraCss' => ['auth'],
            'showUserBadge' => false,
            'showMainTitle' => true,
            'error' => $error,
            'success' => false,
            'email' => $email
        ];
        
        $this->render('auth/login', $data);
    }
    
    /**
     * Show the registration form
     */
    public function showRegister(): void {
        // Redirect if already logged in
        if (User::isLoggedIn()) {
            $this->redirect('/account');
        }
        
        $data = [
            'pageTitle' => 'Inscription - Horus Battle Arena',
            'extraCss' => ['auth'],
            'showUserBadge' => false,
            'showMainTitle' => true,
            'error' => '',
            'username' => '',
            'email' => ''
        ];
        
        $this->render('auth/register', $data);
    }
    
    /**
     * Handle registration
     */
    public function register(): void {
        // Redirect if already logged in
        if (User::isLoggedIn()) {
            $this->redirect('/account');
        }
        
        $username = trim($this->post('username', ''));
        $email = trim($this->post('email', ''));
        $password = $this->post('password', '');
        $passwordConfirm = $this->post('password_confirm', '');
        $error = '';
        
        if ($password !== $passwordConfirm) {
            $error = 'Les mots de passe ne correspondent pas';
        } elseif ($username && $email && $password) {
            $user = new User();
            $result = $user->register($username, $email, $password);
            
            if ($result['success']) {
                $this->redirect('/login?registered=1');
            } else {
                $error = $result['error'];
            }
        } else {
            $error = 'Veuillez remplir tous les champs';
        }
        
        $data = [
            'pageTitle' => 'Inscription - Horus Battle Arena',
            'extraCss' => ['auth'],
            'showUserBadge' => false,
            'showMainTitle' => true,
            'error' => $error,
            'username' => $username,
            'email' => $email
        ];
        
        $this->render('auth/register', $data);
    }
    
    /**
     * Log out
     */
    public function logout(): void {
        User::logout();
        $this->redirect('/');
    }
}
