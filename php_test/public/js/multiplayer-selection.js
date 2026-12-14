/**
 * MULTIPLAYER SELECTION & QUEUE
 * Hero selection and the 1v1 queue
 */

// Global settings (PHP may set them before this script loads)
let API_BASE_PATH = window.API_BASE_PATH || '';

let selectedHeroId = null;
let selectedBlessingId = null;
let queuePollInterval = null;
let countdownInterval = null;
let remainingTime = 30;
let isInQueue = false;

/**
 * Initialise multiplayer selection
 */
function initMultiplayerSelection(apiBasePath) {
    // Use the argument (if a string), else the global set by PHP, else the fallback
    if (apiBasePath && typeof apiBasePath === 'string') {
        API_BASE_PATH = apiBasePath;
    } else if (!API_BASE_PATH) {
        API_BASE_PATH = '../../api.php';
    }
    const form = document.querySelector('.select-screen form');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Read form values
            selectedHeroId = document.querySelector('input[name="hero_choice"]:checked')?.value;
            selectedBlessingId = document.querySelector('input[name="blessing_choice"]:checked')?.value || '';
            
            // Display name
            let displayName = null;
            const displayNameInput = document.getElementById('playerName') || document.getElementById('displayName');
            if (displayNameInput) {
                displayName = displayNameInput.value?.trim();
            }
            
            // A hero must be selected
            if (!selectedHeroId) {
                alert('Veuillez choisir un héros !');
                return;
            }
            
            // Hero data for the preview
            const heroRadio = document.querySelector(`input[name="hero_choice"][value="${selectedHeroId}"]`);
            const heroRow = heroRadio?.closest('.hero-row');
            const heroImg = heroRow?.querySelector('img')?.src || '../../public/media/heroes/placeholder.png';
            const heroType = heroRow?.querySelector('.type-badge')?.textContent || 'Hero';
            const heroName = heroRow?.querySelector('h4')?.textContent || 'Unknown';
            
            // No name given: default to the hero's name
            if (!displayName) {
                displayName = heroName;
            }
            
            // Preview on the queue screen
            document.getElementById('previewImg').src = heroImg;
            document.getElementById('previewName').textContent = displayName;
            document.getElementById('previewType').textContent = heroType + ' (' + heroName + ')';
            
            // Switch to the queue screen
            document.querySelector('.select-screen').style.display = 'none';
            document.getElementById('queueScreen').style.display = 'block';
            
            // Start the countdown
            remainingTime = 30;
            document.getElementById('countdown').textContent = remainingTime;
            
            countdownInterval = setInterval(() => {
                remainingTime--;
                document.getElementById('countdown').textContent = Math.max(0, remainingTime);
            }, 1000);
            
            // Join the queue through the API
            joinQueue(selectedHeroId, displayName, selectedBlessingId);
        });
    }
}

/**
 * Join the matchmaking queue
 */
function joinQueue(heroId, displayName, blessingId) {
    let body = 'hero_id=' + encodeURIComponent(heroId) + '&display_name=' + encodeURIComponent(displayName);
    if (blessingId) {
        body += '&blessing_id=' + encodeURIComponent(blessingId);
    }

    fetch(API_BASE_PATH + '?action=join_queue', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'matched') {
            // Matched immediately
            goToMatch(data.matchId);
        } else if (data.status === 'waiting') {
            // Waiting: start polling
            isInQueue = true;
            updateQueueInfo(data.queue_count || 0);
            queuePollInterval = setInterval(pollQueueStatus, 2000);
        } else if (data.status === 'error') {
            console.error('Join queue error:', data.message);
            showQueueError(data.message);
        }
    })
    .catch(err => {
        console.error('Join queue failed:', err);
        showQueueError('Erreur de connexion au serveur');
    });
}

/**
 * Poll queue status
 */
function pollQueueStatus() {
    fetch(API_BASE_PATH + '?action=poll_queue', {
        credentials: 'same-origin'
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'matched' || data.status === 'timeout') {
            // Match found (PvP, or a bot after the timeout)
            goToMatch(data.matchId);
        } else if (data.status === 'waiting') {
            updateQueueInfo(data.queue_count || 0);
        } else if (data.status === 'error') {
            console.error('Poll error:', data.message);
        }
    })
    .catch(err => {
        console.error('Poll failed:', err);
    });
}

/**
 * Redirect to the match
 */
function goToMatch(matchId) {
    // Stop intervals
    if (queuePollInterval) clearInterval(queuePollInterval);
    if (countdownInterval) clearInterval(countdownInterval);
    
    // Go to the combat page (uses APP_BASE_PATH when set)
    const basePath = window.APP_BASE_PATH || '/nodeTest2/mood-checker/php_test/app/';
    window.location.href = basePath + 'game/multiplayer-combat?match_id=' + matchId;
}

/**
 * Update queue info
 */
function updateQueueInfo(count) {
    const queueInfo = document.getElementById('queueInfo');
    if (queueInfo) {
        if (count > 0) {
            queueInfo.textContent = count + ' joueur(s) en recherche';
            queueInfo.style.color = '#4ade80';
        } else {
            queueInfo.textContent = 'Recherche en cours...';
            queueInfo.style.color = '#b8860b';
        }
    }
}

/**
 * Show an error on the queue screen
 */
function showQueueError(message) {
    if (countdownInterval) clearInterval(countdownInterval);
    if (queuePollInterval) clearInterval(queuePollInterval);
    
    const countdown = document.getElementById('countdown');
    if (countdown) {
        countdown.textContent = '!';
        countdown.style.color = '#ff4444';
    }
    
    alert('Erreur: ' + message);
    cancelQueue();
}

/**
 * Cancel matchmaking and leave the queue
 */
function cancelQueue() {
    if (countdownInterval) clearInterval(countdownInterval);
    if (queuePollInterval) clearInterval(queuePollInterval);
    
    // Tell the server we are leaving
    if (isInQueue) {
        fetch(API_BASE_PATH + '?action=leave_queue', {
            method: 'POST',
            credentials: 'same-origin'
        }).catch(() => {});
        isInQueue = false;
    }
    
    // Back to selection
    document.getElementById('queueScreen').style.display = 'none';
    document.querySelector('.select-screen').style.display = 'block';
    
    selectedHeroId = null;
}

// Initialise on DOMContentLoaded
document.addEventListener('DOMContentLoaded', initMultiplayerSelection);
