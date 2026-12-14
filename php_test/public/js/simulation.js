/**
 * SIMULATION PAGE
 * Simulation tabs and forms
 */

// Global settings (set by initSimulation)
let NB_PERSONNAGES = 0;
let NB_BLESSINGS = 0;
let NB_MATCHUPS_CLASSIC = 0;
let COMBATS_PER_SECOND_CLASSIC = 3600 / 3; // 3600 fights in 3 seconds (classic)
let COMBATS_PER_SECOND_BLESSING = 3600 / 5; // 3600 fights in 5 seconds (blessings)
let activateBlessingTab = false;

// Loading screen for the forms
const loadingMessages = [
    "Préparation des combats...",
    "Les guerriers s'échauffent...",
    "Analyse des stratégies...",
    "Calcul des statistiques...",
    "Simulation en cours...",
    "Les bénédictions s'activent...",
    "Combat épique en cours..."
];

let messageIndex = 0;
let loadingInterval;

/**
 * Format a duration in seconds/minutes
 */
function formatTime(seconds) {
    if (seconds < 60) {
        return `~${Math.ceil(seconds)}s`;
    } else {
        const mins = Math.floor(seconds / 60);
        const secs = Math.ceil(seconds % 60);
        return `~${mins}min ${secs}s`;
    }
}

/**
 * Number of fights in blessing mode
 */
function calculateBlessingCombats() {
    const heroSelect = document.getElementById('hero_select').value;
    const blessingSelect = document.getElementById('blessing_select').value;
    const opponentMode = document.getElementById('opponent_blessing_mode').value;
    const combatsPerMatchup = parseInt(document.getElementById('combats_count_blessing').value) || 10;
    
    // Heroes tested
    const nbHeroes = (heroSelect === 'all') ? NB_PERSONNAGES : 1;
    
    // Blessings tested for the hero
    const nbHeroBlessings = (blessingSelect === 'all') ? NB_BLESSINGS : 1;
    
    // Opponents (every hero but itself)
    const nbOpponents = NB_PERSONNAGES - 1;
    
    // Opponent blessings
    const nbOpponentBlessings = (opponentMode === 'all') ? NB_BLESSINGS : 1;
    
    // Total = heroes * hero_blessings * opponents * opponent_blessings * fights_per_matchup
    return nbHeroes * nbHeroBlessings * nbOpponents * nbOpponentBlessings * combatsPerMatchup;
}

/**
 * Live fight count (classic)
 */
function updateClassicEstimate() {
    const combatsInput = document.getElementById('combats_count');
    if (!combatsInput) return;
    
    const combats = parseInt(combatsInput.value) || 0;
    const totalCombats = combats * NB_MATCHUPS_CLASSIC;
    
    const totalEl = document.getElementById('totalCombats');
    if (totalEl) totalEl.textContent = totalCombats.toLocaleString('fr-FR');
    
    const estimatedSeconds = totalCombats / COMBATS_PER_SECOND_CLASSIC;
    const timeEl = document.getElementById('timeEstimateClassic');
    if (timeEl) timeEl.textContent = formatTime(estimatedSeconds);
}

/**
 * Live fight count (blessings)
 */
function updateBlessingEstimate() {
    const totalCombats = calculateBlessingCombats();
    
    const totalEl = document.getElementById('totalCombatsBlessing');
    if (totalEl) totalEl.textContent = totalCombats.toLocaleString('fr-FR');
    
    const estimatedSeconds = totalCombats / COMBATS_PER_SECOND_BLESSING;
    const timeEl = document.getElementById('timeEstimateBlessing');
    if (timeEl) timeEl.textContent = formatTime(estimatedSeconds);
}

/**
 * Show the loading screen
 */
function showLoading(totalCombats, isBlessing = false) {
    const overlay = document.getElementById('loadingOverlay');
    const subtext = document.getElementById('loadingSubtext');
    const combatCountEl = document.getElementById('loadingCombatCount');
    const timeEstimateEl = document.getElementById('loadingTimeEstimate');
    
    if (!overlay) return;
    
    // Fight count
    if (combatCountEl) combatCountEl.textContent = totalCombats.toLocaleString('fr-FR') + ' combats';
    
    // Estimated duration
    const combatsPerSecond = isBlessing ? COMBATS_PER_SECOND_BLESSING : COMBATS_PER_SECOND_CLASSIC;
    const estimatedSeconds = totalCombats / combatsPerSecond;
    if (timeEstimateEl) timeEstimateEl.textContent = 'Temps estimé : ' + formatTime(estimatedSeconds);
    
    overlay.classList.add('active');
    
    // Rotate the message every 2 seconds
    loadingInterval = setInterval(() => {
        messageIndex = (messageIndex + 1) % loadingMessages.length;
        if (subtext) subtext.textContent = loadingMessages[messageIndex];
    }, 2000);
}

/**
 * Tabs
 */
function setupTabs() {
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            // Deactivate every tab
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            // Activate the clicked tab
            this.classList.add('active');
            const tabId = 'tab-' + this.dataset.tab;
            document.getElementById(tabId).classList.add('active');
        });
    });
    
    // Open the blessing tab when it has results
    if (activateBlessingTab) {
        const blessingBtn = document.querySelector('[data-tab="blessing"]');
        if (blessingBtn) blessingBtn.click();
    }
}

/**
 * Forms
 */
function setupForms() {
    // Input listener on the classic form
    const combatsInput = document.getElementById('combats_count');
    if (combatsInput) {
        combatsInput.addEventListener('input', updateClassicEstimate);
    }
    
    // Submit listener on the classic form
    const classicForm = document.querySelector('#tab-classic .simulation-form');
    if (classicForm) {
        classicForm.addEventListener('submit', function(e) {
            const combatsPerMatchup = parseInt(document.getElementById('combats_count').value) || 10;
            const totalCombats = NB_MATCHUPS_CLASSIC * combatsPerMatchup;
            showLoading(totalCombats, false);
        });
    }
    
    // Submit listener on the blessing form
    const blessingForm = document.querySelector('#tab-blessing .simulation-form');
    if (blessingForm) {
        blessingForm.addEventListener('submit', function(e) {
            const totalCombats = calculateBlessingCombats();
            showLoading(totalCombats, true);
        });
    }
    
    // Live updates for the blessing form
    const heroSelect = document.getElementById('hero_select');
    const blessingSelect = document.getElementById('blessing_select');
    const opponentMode = document.getElementById('opponent_blessing_mode');
    const combatsBlessingInput = document.getElementById('combats_count_blessing');
    
    if (heroSelect) heroSelect.addEventListener('change', updateBlessingEstimate);
    if (blessingSelect) blessingSelect.addEventListener('change', updateBlessingEstimate);
    if (opponentMode) opponentMode.addEventListener('change', updateBlessingEstimate);
    if (combatsBlessingInput) combatsBlessingInput.addEventListener('input', updateBlessingEstimate);
}

/**
 * Initialise the simulation page
 * @param {Object} config - Settings from PHP
 * @param {number} config.nbPersonnages - Number of characters
 * @param {number} config.nbBlessings - Number of blessings
 * @param {number} config.nbMatchups - Number of classic matchups
 * @param {boolean} config.hasBlessingResults - Whether blessing results exist
 */
function initSimulation(config) {
    NB_PERSONNAGES = config.nbPersonnages || 0;
    NB_BLESSINGS = config.nbBlessings || 0;
    NB_MATCHUPS_CLASSIC = config.nbMatchups || (NB_PERSONNAGES * (NB_PERSONNAGES - 1)) / 2;
    activateBlessingTab = config.hasBlessingResults || false;
    
    setupTabs();
    setupForms();
    
    // Initial estimates
    updateClassicEstimate();
    updateBlessingEstimate();
}

// Expose globally
window.initSimulation = initSimulation;
