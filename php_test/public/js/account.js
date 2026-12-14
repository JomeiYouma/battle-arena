/**
 * ACCOUNT PAGE
 * Tabs and features of the user account page
 */

/**
 * Switch tab (called from an onclick handler)
 * @param {string} tabName - Tab name
 */
function switchTab(tabName) {
    switchTabDirect(tabName, event.target);
}

/**
 * Switch tab given the button element
 * @param {string} tabName - Tab name
 * @param {HTMLElement} buttonElement - Clicked button element
 */
function switchTabDirect(tabName, buttonElement) {
    // Hide every tab
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show the selected tab
    const tabElement = document.getElementById(tabName + '-tab');
    if (tabElement) {
        tabElement.classList.add('active');
    }
    if (buttonElement) {
        buttonElement.classList.add('active');
    }
}

/**
 * Confirm team deletion
 * @param {string} teamName - Name of the team to delete
 * @returns {boolean} - True if confirmed
 */
function confirmDelete(teamName) {
    return confirm(`Êtes-vous sûr de vouloir supprimer l'équipe "${teamName}" ?`);
}

/**
 * Initialise the account page
 * @param {Object} config - Settings from PHP
 * @param {string} config.postTabToSelect - Tab to select after a POST action
 */
function initAccountPage(config = {}) {
    // Tooltips
    if (typeof initializeTooltipSystem === 'function') {
        initializeTooltipSystem();
    }
    
    // Priority 1: ?tab= URL parameter
    const urlTab = new URLSearchParams(window.location.search).get('tab');
    // Priority 2: POST action (adding a hero -> teams)
    const postTabToSelect = config.postTabToSelect || '';
    
    const tabToSelect = urlTab || postTabToSelect || 'stats';
    const validTabs = ['stats', 'stats5v5', 'teams'];
    
    if (validTabs.includes(tabToSelect)) {
        // Find the matching button
        const buttons = document.querySelectorAll('.tab-button');
        const tabIndex = validTabs.indexOf(tabToSelect);
        if (buttons[tabIndex]) {
            switchTabDirect(tabToSelect, buttons[tabIndex]);
        }
    }
}

// Expose globally
window.switchTab = switchTab;
window.switchTabDirect = switchTabDirect;
window.confirmDelete = confirmDelete;
window.initAccountPage = initAccountPage;
