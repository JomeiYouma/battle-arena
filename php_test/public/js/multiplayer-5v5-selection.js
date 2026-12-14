/**
 * MULTIPLAYER 5v5 SELECTION - Queue System
 * Team selection and 5v5 matchmaking
 */

// Global settings (initialised from PHP)
let ASSET_BASE_PATH = '';
let API_BASE_PATH = '';
let APP_BASE_PATH = '';
let PLAYER_DISPLAY_NAME = 'Joueur';

let selectedTeamData = null;
let queueInterval = null;
let queueSeconds = 0;
const MAX_QUEUE_TIME = 30;

/**
 * Initialise the module with PHP settings
 */
function init5v5Selection(assetBasePath, displayName, apiBasePath, appBasePath) {
    ASSET_BASE_PATH = assetBasePath;
    PLAYER_DISPLAY_NAME = displayName;
    API_BASE_PATH = apiBasePath || '../../api.php';
    APP_BASE_PATH = appBasePath || '/nodeTest2/mood-checker/php_test/app/';
    
    // Cancel button
    const cancelBtn = document.getElementById('cancelQueue');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', cancelQueue);
    }
}

/**
 * Select a team and start matchmaking
 */
function selectTeam(teamId, teamName, membersData) {
    // Convert member data to the format the API expects,
    // including each hero's blessing_id
    const teamHeroes = membersData.map(member => ({
        id: member.hero_id,
        name: member.name,
        type: member.type,
        pv: parseInt(member.pv),
        atk: parseInt(member.atk),
        def: parseInt(member.def),
        speed: parseInt(member.speed),
        blessing_id: member.blessing_id || null,
        images: {
            p1: member.image_p1 || 'media/heroes/default.png',
            p2: member.image_p2 || 'media/heroes/default.png'
        }
    }));
    
    selectedTeamData = {
        team_id: teamId,
        team_name: teamName,
        heroes: teamHeroes
    };
    
    // Team preview on the queue screen
    const previewContainer = document.getElementById('queueTeamPreview');
    previewContainer.innerHTML = teamHeroes.map(hero => {
        const imgPath = hero.images && hero.images.p1 ? ASSET_BASE_PATH + hero.images.p1 : ASSET_BASE_PATH + 'media/heroes/default.png';
        return `<img src="${imgPath}" alt="${hero.name}" title="${hero.name}">`;
    }).join('');
    
    // Switch to the queue screen
    document.getElementById('selectionScreen').style.display = 'none';
    document.getElementById('queueScreen').style.display = 'block';
    
    startQueue();
}

/**
 * Start matchmaking
 */
function startQueue() {
    queueSeconds = 0;
    updateQueueDisplay();
    
    fetch(API_BASE_PATH + '?action=join_queue_5v5', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            team: selectedTeamData.heroes,  // Includes each hero's blessing_id
            team_id: selectedTeamData.team_id,
            team_name: selectedTeamData.team_name,
            display_name: PLAYER_DISPLAY_NAME
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'error') {
            alert('Erreur: ' + data.message);
            cancelQueue();
            return;
        }
        
        // Start polling
        queueInterval = setInterval(pollQueue, 1000);
    })
    .catch(err => {
        console.error('Join queue error:', err);
        alert('Erreur de connexion au serveur');
        cancelQueue();
    });
}

/**
 * Check queue status
 */
function pollQueue() {
    queueSeconds++;
    updateQueueDisplay();
    
    fetch(API_BASE_PATH + '?action=poll_queue_5v5', {
        credentials: 'same-origin'
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'matched') {
            // Match found
            clearInterval(queueInterval);
            window.location.href = APP_BASE_PATH + 'game/multiplayer-combat?match_id=' + data.match_id;
        } else if (data.status === 'waiting') {
            // Still waiting
            if (queueSeconds >= MAX_QUEUE_TIME) {
                forceMatchWithBot();
            }
        } else if (data.status === 'error') {
            clearInterval(queueInterval);
            alert('Erreur: ' + data.message);
            cancelQueue();
        }
    })
    .catch(err => {
        console.error('Poll error:', err);
    });
}

/**
 * Update the timer display
 */
function updateQueueDisplay() {
    document.getElementById('queueSeconds').textContent = queueSeconds;
    const progressPercent = Math.min((queueSeconds / MAX_QUEUE_TIME) * 100, 100);
    document.getElementById('queueProgressBar').style.width = progressPercent + '%';
}

/**
 * Force a match against a bot
 */
function forceMatchWithBot() {
    clearInterval(queueInterval);
    
    fetch(API_BASE_PATH + '?action=force_bot_match_5v5', {
        method: 'POST',
        credentials: 'same-origin'
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'ok' && data.match_id) {
            window.location.href = APP_BASE_PATH + 'game/multiplayer-combat?match_id=' + data.match_id;
        } else {
            alert('Erreur lors de la création du match contre le bot');
            cancelQueue();
        }
    })
    .catch(err => {
        console.error('Bot match error:', err);
        alert('Erreur de connexion');
        cancelQueue();
    });
}

/**
 * Cancel matchmaking
 */
function cancelQueue() {
    clearInterval(queueInterval);
    
    fetch(API_BASE_PATH + '?action=leave_queue_5v5', {
        method: 'POST',
        credentials: 'same-origin'
    }).catch(() => {}); // Errors are irrelevant here
    
    // Back to the selection screen
    document.getElementById('queueScreen').style.display = 'none';
    document.getElementById('selectionScreen').style.display = 'block';
    
    // Reset
    queueSeconds = 0;
    selectedTeamData = null;
}
