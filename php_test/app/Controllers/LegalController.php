<?php
/**
 * LEGALCONTROLLER - Legal pages
 */

class LegalController extends Controller {
    
    /**
     * Legal notice page
     */
    public function index(): void {
        $data = [
            'pageTitle' => 'Mentions Légales - Horus Battle Arena',
            'extraCss' => [],
            'showUserBadge' => false,
            'showMainTitle' => true,
        ];
        
        $this->render('legal/index', $data);
    }
}
