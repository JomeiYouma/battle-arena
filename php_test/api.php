<?php
/** API - Multiplayer queue & combat */

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/autoload.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set JSON header AFTER error setup but BEFORE any processing
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';
$sessionId = session_id();

try {
    switch ($action) {
        // ===== JOIN QUEUE =====
        case 'join_queue':
            if (!isset($_POST['hero_id'])) {
                throw new Exception("Héros non sélectionné");
            }
            
            // Load hero stats from the database
            $heroManager = new HeroManager();
            $heroModel = null;
            $allHeroes = $heroManager->getAll();
            foreach ($allHeroes as $h) {
                if ($h->getHeroId() === $_POST['hero_id']) {
                    $heroModel = $h;
                    break;
                }
            }
            
            if (!$heroModel) throw new Exception("Héros invalide");
            $heroData = $heroModel->toArray();
            
            // Get the display_name
            $displayName = isset($_POST['display_name']) && !empty(trim($_POST['display_name'])) 
                ? trim($_POST['display_name']) 
                : $heroData['name'];
            
            // Store in session (including images for later use)
            $_SESSION['queueHeroId'] = $_POST['hero_id'];
            $_SESSION['queueStartTime'] = time();
            $_SESSION['queueHeroData'] = $heroData;
            $_SESSION['queueDisplayName'] = $displayName;
            $blessingId = $_POST['blessing_id'] ?? null;
            $_SESSION['queueBlessingId'] = $blessingId;
            
            // User ID, if logged in
            $userId = User::isLoggedIn() ? User::getCurrentUserId() : null;
            
            $queue = new MatchQueue();
            $result = $queue->findMatch($sessionId, $heroData, $displayName, $userId, $blessingId);
            
            echo json_encode($result);
            break;
        
        // ===== POLL QUEUE (check for match) =====
        case 'poll_queue':
            $queue = new MatchQueue();
            $result = $queue->checkMatchStatus($sessionId);
            echo json_encode($result);
            break;
        
        // ===== LEAVE QUEUE =====
        case 'leave_queue':
            $queue = new MatchQueue();
            $queue->removeFromQueue($sessionId);
            echo json_encode(['status' => 'ok']);
            break;
        
        // ===== JOIN QUEUE 5v5 =====
        case 'join_queue_5v5':
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!$input || !isset($input['team']) || count($input['team']) !== 5) {
                throw new Exception("Équipe invalide (5 héros requis)");
            }
            
            $displayName = $input['display_name'] ?? 'Joueur';
            $teamName = $input['team_name'] ?? $displayName; // Team name (may differ from display_name)
            $blessingId = $input['blessing_id'] ?? null;
            
            // Store in the session
            $_SESSION['queue5v5StartTime'] = time();
            $_SESSION['queue5v5Team'] = $input['team'];
            $_SESSION['queue5v5DisplayName'] = $displayName;
            $_SESSION['queue5v5TeamName'] = $teamName;
            $_SESSION['queue5v5BlessingId'] = $blessingId;
            $_SESSION['queue5v5Status'] = 'waiting';
            
            // Append to the queue file
            $queueFile = DATA_PATH . '/queue_5v5.json';
            $queue5v5 = file_exists($queueFile) ? json_decode(file_get_contents($queueFile), true) : [];
            
            $queue5v5[$sessionId] = [
                'session_id' => $sessionId,
                'user_id' => $_SESSION['user_id'] ?? null,
                'team' => $input['team'],
                'display_name' => $displayName,
                'team_name' => $teamName,
                'blessing_id' => $blessingId,
                'joined_at' => time()
            ];
            
            file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
            
            echo json_encode(['status' => 'ok']);
            break;
        
        // ===== POLL QUEUE 5v5 =====
        case 'poll_queue_5v5':
            
            if (!isset($_SESSION['queue5v5Status'])) {
                echo json_encode(['status' => 'error', 'message' => 'Pas dans la queue']);
                break;
            }
            
            // Has a match been created?
            if (isset($_SESSION['matchId'])) {
                echo json_encode([
                    'status' => 'matched',
                    'match_id' => $_SESSION['matchId']
                ]);
                unset($_SESSION['queue5v5Status']);
                break;
            }
            
            // Are other players queued?
            $queueFile = DATA_PATH . '/queue_5v5.json';
            if (file_exists($queueFile)) {
                $queue5v5 = json_decode(file_get_contents($queueFile), true);
                
                // CLEANUP: drop stale entries (older than 2 minutes)
                $cleanupTimeout = 120;
                $now = time();
                $cleaned = false;
                foreach ($queue5v5 as $sid => $player) {
                    $joinedAt = $player['joined_at'] ?? 0;
                    if (($now - $joinedAt) > $cleanupTimeout && !isset($player['match_id'])) {
                        unset($queue5v5[$sid]);
                        $cleaned = true;
                    }
                }
                if ($cleaned) {
                    file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
                }
                
                // First, check whether this player was already matched
                if (isset($queue5v5[$sessionId]['match_id'])) {
                    $matchId = $queue5v5[$sessionId]['match_id'];
                    $_SESSION['matchId'] = $matchId;
                    unset($_SESSION['queue5v5Status']);
                    
                    // Remove from the queue
                    unset($queue5v5[$sessionId]);
                    file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
                    
                    echo json_encode([
                        'status' => 'matched',
                        'match_id' => $matchId
                    ]);
                    break;
                }
                
                // Look for an opponent
                foreach ($queue5v5 as $sid => $player) {
                    
                    if ($sid !== $sessionId && !isset($player['match_id'])) {
                        // Match found: create it
                        $matchId = uniqid('match_5v5_');
                        $now = time();
                        
                        // Read the current player's data from the queue (more reliable than the session)
                        $currentPlayerData = $queue5v5[$sessionId] ?? null;
                        $currentDisplayName = $currentPlayerData['display_name'] ?? $_SESSION['queue5v5DisplayName'] ?? 'Joueur 1';
                        $currentTeamName = $currentPlayerData['team_name'] ?? $_SESSION['queue5v5TeamName'] ?? $currentDisplayName;
                        $currentTeam = $currentPlayerData['team'] ?? $_SESSION['queue5v5Team'] ?? [];
                        $currentBlessingId = $currentPlayerData['blessing_id'] ?? $_SESSION['queue5v5BlessingId'] ?? null;
                        $currentUserId = $currentPlayerData['user_id'] ?? $_SESSION['user_id'] ?? null;
                        $opponentUserId = $player['user_id'] ?? null;
                        $opponentTeamName = $player['team_name'] ?? $player['display_name'] ?? 'Équipe adverse';
                        
                        $matchData = [
                            'id' => $matchId,
                            'created_at' => $now,
                            'status' => 'active',
                            'mode' => '5v5',
                            'turn' => 1,
                            'player1' => [
                                'session' => $sessionId,
                                'display_name' => $currentDisplayName,
                                'team_name' => $currentTeamName,
                                'user_id' => $currentUserId,
                                'team_id' => 1,
                                'heroes' => $currentTeam,
                                'blessing_id' => $currentBlessingId,
                                'last_poll' => $now
                            ],
                            'player2' => [
                                'session' => $sid,
                                'display_name' => $player['display_name'],
                                'team_name' => $opponentTeamName,
                                'user_id' => $opponentUserId,
                                'team_id' => 2,
                                'heroes' => $player['team'],
                                'blessing_id' => $player['blessing_id'],
                                'last_poll' => $now
                            ],
                            'logs' => ["🏆 MATCH 5v5 DÉMARRÉ"],
                            'current_turn_actions' => [],
                            'last_update' => $now
                        ];
                        
                        // Save the match
                        $matchesDir = DATA_PATH . '/matches/';
                        if (!is_dir($matchesDir)) {
                            mkdir($matchesDir, 0777, true);
                        }
                        
                        $matchFile = $matchesDir . $matchId . '.json';
                        file_put_contents($matchFile, json_encode($matchData, JSON_PRETTY_PRINT));
                        
                        // Initialise the combat
                        $stateFile = $matchesDir . $matchId . '.state';
                        try {
                            $combat = TeamCombat::create($matchData['player1'], $matchData['player2']);
                            if ($combat) {
                                $combat->save($stateFile);
                            } else {
                                error_log("ERROR: TeamCombat::create() returned null");
                            }
                        } catch (Exception $e) {
                            error_log("ERROR creating TeamCombat: " . $e->getMessage());
                        }
                        
                        // Mark both players as matched, WITH the match_id
                        $queue5v5[$sid]['match_id'] = $matchId;
                        $queue5v5[$sessionId]['match_id'] = $matchId;
                        file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
                        
                        // Store in the session
                        $_SESSION['matchId'] = $matchId;
                        unset($_SESSION['queue5v5Status']);
                        
                        // Remove the current player from the queue
                        unset($queue5v5[$sessionId]);
                        file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
                        
                        echo json_encode([
                            'status' => 'matched',
                            'match_id' => $matchId
                        ]);
                        break 2; // Leave both the foreach and the switch
                    }
                }
            }
            
            // Still waiting
            echo json_encode(['status' => 'waiting']);
            break;
        
        // ===== FORCE BOT MATCH 5v5 =====
        case 'force_bot_match_5v5':
            if (!isset($_SESSION['queue5v5Team'])) {
                echo json_encode(['status' => 'error', 'message' => 'Pas d\'équipe en queue']);
                break;
            }
            
            // Build a random bot team with HeroManager
            $heroManager = new HeroManager();
            $allHeroModels = $heroManager->getAll();
            shuffle($allHeroModels);
            $botTeamModels = array_slice($allHeroModels, 0, 5);
            
            // Convert Hero objects to the format TeamCombat expects
            $botTeam = array_map(function($hero) {
                return $hero->toArray();
            }, $botTeamModels);
            
            // Player data from the queue or the session
            $queueFile = DATA_PATH . '/queue_5v5.json';
            $queue5v5 = file_exists($queueFile) ? json_decode(file_get_contents($queueFile), true) : [];
            $currentPlayerData = $queue5v5[$sessionId] ?? null;
            $currentDisplayName = $currentPlayerData['display_name'] ?? $_SESSION['queue5v5DisplayName'] ?? 'Joueur';
            $currentTeam = $currentPlayerData['team'] ?? $_SESSION['queue5v5Team'] ?? [];
            $currentBlessingId = $currentPlayerData['blessing_id'] ?? $_SESSION['queue5v5BlessingId'] ?? null;
            $currentUserId = $currentPlayerData['user_id'] ?? $_SESSION['user_id'] ?? null;
            
            $matchId = uniqid('match_5v5_bot_');
            $now = time();
            
            $matchData = [
                'id' => $matchId,
                'created_at' => $now,
                'status' => 'active',
                'mode' => '5v5',
                'turn' => 1,
                'player1' => [
                    'session' => $sessionId,
                    'display_name' => $currentDisplayName,
                    'user_id' => $currentUserId,
                    'team_id' => 1,
                    'heroes' => $currentTeam,
                    'blessing_id' => $currentBlessingId,
                    'last_poll' => $now
                ],
                'player2' => [
                    'session' => 'bot_' . uniqid(),
                    'display_name' => 'Équipe Bot',
                    'user_id' => null,
                    'is_bot' => true,
                    'team_id' => 2,
                    'heroes' => $botTeam,
                    'blessing_id' => null,
                    'last_poll' => $now
                ],
                'logs' => ["🏆 MATCH 5v5 vs BOT"],
                'current_turn_actions' => [],
                'last_update' => $now
            ];
            
            $matchesDir = DATA_PATH . '/matches/';
            if (!is_dir($matchesDir)) {
                mkdir($matchesDir, 0777, true);
            }
            
            $matchFile = $matchesDir . $matchId . '.json';
            file_put_contents($matchFile, json_encode($matchData, JSON_PRETTY_PRINT));
            
            $stateFile = $matchesDir . $matchId . '.state';
            $combat = TeamCombat::create($matchData['player1'], $matchData['player2']);
            if ($combat) {
                $combat->save($stateFile);
            }
            
            $_SESSION['matchId'] = $matchId;
            unset($_SESSION['queue5v5Status']);
            
            echo json_encode(['status' => 'ok', 'match_id' => $matchId]);
            break;
        
        // ===== LEAVE QUEUE 5v5 =====
        case 'leave_queue_5v5':
            $queueFile = DATA_PATH . '/queue_5v5.json';
            if (file_exists($queueFile)) {
                $queue5v5 = json_decode(file_get_contents($queueFile), true);
                unset($queue5v5[$sessionId]);
                file_put_contents($queueFile, json_encode($queue5v5, JSON_PRETTY_PRINT));
            }
            
            unset($_SESSION['queue5v5Status']);
            unset($_SESSION['queue5v5Team']);
            
            echo json_encode(['status' => 'ok']);
            break;
        
        // ===== POLL COMBAT STATE =====
        case 'poll_status':
            $matchId = $_GET['match_id'] ?? null;
            
            if (!$matchId) {
                throw new Exception("Match ID manquant");
            }
            
            $matchFile = DATA_PATH . '/matches/' . $matchId . '.json';
            if (!file_exists($matchFile)) {
                throw new Exception("Match non trouvé: $matchFile");
            }
            
            // EXCLUSIVE LOCK to update last_poll
            $fp = fopen($matchFile, 'r+');
            if (!flock($fp, LOCK_EX)) {
                throw new Exception("Impossible de verrouiller le match");
            }
            
            $metaData = json_decode(stream_get_contents($fp), true);
            
            if (!$metaData) {
                flock($fp, LOCK_UN);
                fclose($fp);
                throw new Exception("Impossible de décoder le match JSON");
            }
            
            // Determine the role
            $isP1 = ($metaData['player1']['session'] === $sessionId);
            $myRole = $isP1 ? 'p1' : 'p2';
            $oppRole = $isP1 ? 'p2' : 'p1';
            $myPlayerKey = $isP1 ? 'player1' : 'player2';
            $oppPlayerKey = $isP1 ? 'player2' : 'player1';
            
            // Update our last_poll
            $now = time();
            $metaData[$myPlayerKey]['last_poll'] = $now;
            
            // Is the opponent AFK (no poll for 60 seconds)? PvP and 5v5
            $AFK_TIMEOUT = 60;
            $opponentAFK = false;
            $isPvPMatch = in_array($metaData['mode'] ?? '', ['pvp', '5v5']);
            if ($isPvPMatch && $metaData['status'] === 'active' && !isset($metaData[$oppPlayerKey]['is_bot'])) {
                $oppLastPoll = $metaData[$oppPlayerKey]['last_poll'] ?? $metaData['created_at'];
                if (($now - $oppLastPoll) > $AFK_TIMEOUT) {
                    $opponentAFK = true;
                    $metaData['status'] = 'finished';
                    $metaData['winner'] = $myPlayerKey;
                    $metaData['logs'][] = "⚠️ " . ($metaData[$oppPlayerKey]['display_name'] ?? 'Adversaire') . " est AFK. Victoire par forfait!";
                }
            }
            
            // Save changes
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($metaData, JSON_PRETTY_PRINT));
            flock($fp, LOCK_UN);
            fclose($fp);
            
            // Load combat state
            $stateFile = DATA_PATH . '/matches/' . $matchId . '.state';
            $multiCombat = MultiCombat::load($stateFile);
            
            if (!$multiCombat) {
                // Initialise the combat
                try {
                    // Is this a 5v5 match?
                    if (($metaData['mode'] ?? '') === '5v5') {
                        $multiCombat = TeamCombat::create($metaData['player1'], $metaData['player2']);
                    } else {
                        $multiCombat = MultiCombat::create($metaData['player1'], $metaData['player2']);
                    }
                    
                    if (!$multiCombat) {
                        throw new Exception("Impossible de créer l'instance de combat");
                    }
                    if (!$multiCombat->save($stateFile)) {
                        throw new Exception("Impossible de sauvegarder l'état initial du combat");
                    }
                } catch (Exception $e) {
                    throw new Exception("Erreur lors de l'initialisation du combat: " . $e->getMessage());
                }
            }
            
            // Build the response
            try {
                $response = $multiCombat->getStateForUser($sessionId, $metaData);
                $response['status'] = 'active';
                $response['turn'] = $metaData['turn'] ?? 1;
                
                // Handle game over (combat end, forfeit or surrender)
                $isOver = $multiCombat->isOver() || $metaData['status'] === 'finished';
                $response['isOver'] = $isOver;
                
                // Determine the winner
                if ($isOver) {
                    // Surrender or AFK victory: winner is stored in metaData
                    if (isset($metaData['winner'])) {
                        $winnerKey = $metaData['winner'];
                        $iAmWinner = ($winnerKey === $myPlayerKey);
                        $response['winner'] = $iAmWinner ? 'you' : 'opponent';
                        $response['forfeit'] = true;
                    } else if ($opponentAFK) {
                        $response['winner'] = 'you';
                        $response['forfeit'] = true;
                    }
                    // Combat victory - from MultiCombat
                    else if ($multiCombat->isOver()) {
                        // The winner is already in the response via getStateForUser
                    }
                }
                
                // Whose turn is it?
                $actions = $metaData['current_turn_actions'] ?? [];
                
                // Are we playing a bot?
                $oppPlayerData = $isP1 ? $metaData['player2'] : $metaData['player1'];
                $isVsBot = ($metaData['mode'] ?? '') === 'bot' || !empty($oppPlayerData['is_bot']);
                
                $response['waiting_for_me'] = !isset($actions[$myRole]) && !$isOver;
                $response['waiting_for_opponent'] = isset($actions[$myRole]) && !isset($actions[$oppRole]) && !$isVsBot && !$isOver;
                
                // Prefix image paths with the asset base
                $assetBase = '/nodeTest2/mood-checker/php_test/public/';
                if (!empty($response['me']['img'])) {
                    $response['me']['img'] = $assetBase . $response['me']['img'];
                }
                if (!empty($response['opponent']['img'])) {
                    $response['opponent']['img'] = $assetBase . $response['opponent']['img'];
                }
                
                echo json_encode($response);
            } catch (Exception $e) {
                throw new Exception("Erreur lors de la construction de la réponse: " . $e->getMessage());
            }
            break;
        
        // ===== SUBMIT ACTION =====
        case 'submit_move':
            $matchId = $_POST['match_id'] ?? null;
            $move = $_POST['move'] ?? null;
            
            if (!$matchId || !$move) throw new Exception("Données manquantes");
            
            $matchFile = DATA_PATH . '/matches/' . $matchId . '.json';
            if (!file_exists($matchFile)) {
                throw new Exception("Match non trouvé");
            }
            
            // EXCLUSIVE LOCK
            $fp = fopen($matchFile, 'r+');
            if (!flock($fp, LOCK_EX)) {
                throw new Exception("Impossible de verrouiller le match");
            }
            
            $metaData = json_decode(stream_get_contents($fp), true);
            if (!$metaData) {
                flock($fp, LOCK_UN);
                fclose($fp);
                throw new Exception("Impossible de décoder le match JSON");
            }
            
            // Determine the role - WITH VALIDATION
            $isP1 = ($metaData['player1']['session'] === $sessionId);
            $isP2 = ($metaData['player2']['session'] === $sessionId);
            
            if (!$isP1 && !$isP2) {
                flock($fp, LOCK_UN);
                fclose($fp);
                throw new Exception("Vous n'êtes pas un joueur de ce match");
            }
            
            $myRole = $isP1 ? 'p1' : 'p2';
            $oppRole = $isP1 ? 'p2' : 'p1';
            
            $metaData['current_turn_actions'][$myRole] = $move;
            
            // Is the opponent a bot?
            $oppPlayerData = $isP1 ? $metaData['player2'] : $metaData['player1'];
            $isVsBot = ($metaData['mode'] ?? '') === 'bot' || !empty($oppPlayerData['is_bot']);
            
            // Against a bot, generate the bot's action
            if ($isVsBot) {
                $metaData['current_turn_actions'][$oppRole] = generateBotMove($metaData, $oppRole);
            }
            
            // Have both players played?
            $p1Played = isset($metaData['current_turn_actions']['p1']);
            $p2Played = isset($metaData['current_turn_actions']['p2']);
            $bothPlayed = $p1Played && $p2Played;
            
            if ($bothPlayed) {
                // Resolve the turn
                $stateFile = DATA_PATH . '/matches/' . $matchId . '.state';
                $multiCombat = MultiCombat::load($stateFile);
                
                if (!$multiCombat) {
                    throw new Exception("Impossible de charger l'état du combat");
                }
                
                $p1Move = $metaData['current_turn_actions']['p1'];
                $p2Move = $metaData['current_turn_actions']['p2'] ?? 'attack';
                
                $multiCombat->resolveMultiTurn($p1Move, $p2Move);
                
                // In 5v5, check for deaths and flag forced switches
                if ($multiCombat instanceof TeamCombat) {
                    $multiCombat->checkAndMarkForcedSwitches();
                }
                
                if (!$multiCombat->save($stateFile)) {
                    throw new Exception("Impossible de sauvegarder l'état du combat");
                }
                
                // Advance the turn
                $metaData['turn'] = ($metaData['turn'] ?? 1) + 1;
                $metaData['current_turn_actions'] = [];
                $metaData['last_update'] = time();
                
                if ($multiCombat->isOver()) {
                    $metaData['status'] = 'finished';
                    
                    // Record stats for PvP and 5v5 (not for bots)
                    $mode = $metaData['mode'] ?? '';
                    $isVsBotMatch = $mode === 'bot' || !empty($metaData['player2']['is_bot']);
                    
                    if (!$isVsBotMatch && ($mode === 'pvp' || $mode === '5v5')) {
                        $winnerId = $multiCombat->getWinnerId(); // 'p1' or 'p2'
                        
                        // User info, if available
                        $p1UserId = $metaData['player1']['user_id'] ?? null;
                        $p2UserId = $metaData['player2']['user_id'] ?? null;
                        
                        $userModel = new User();
                        $matchUuid = $matchId; // The matchId doubles as the match UUID
                        
                        if ($mode === '5v5') {
                            // 5v5: record every hero of each team
                            $p1Heroes = array_column($metaData['player1']['heroes'] ?? [], 'id');
                            $p2Heroes = array_column($metaData['player2']['heroes'] ?? [], 'id');
                            $p1TeamName = $metaData['player1']['team_name'] ?? 'Équipe 1';
                            $p2TeamName = $metaData['player2']['team_name'] ?? 'Équipe 2';
                            $p1DisplayName = $metaData['player1']['display_name'] ?? 'Joueur 1';
                            $p2DisplayName = $metaData['player2']['display_name'] ?? 'Joueur 2';
                            
                            // Record for P1 (all heroes of the team)
                            if ($p1UserId && !empty($p1Heroes)) {
                                $userModel->recordTeamCombat(
                                    $p1UserId,
                                    $p1Heroes,
                                    $winnerId === 'p1',
                                    $p1TeamName,
                                    $p2DisplayName,
                                    $matchUuid
                                );
                            }
                            
                            // Record for P2 (all heroes of the team)
                            if ($p2UserId && !empty($p2Heroes)) {
                                $userModel->recordTeamCombat(
                                    $p2UserId,
                                    $p2Heroes,
                                    $winnerId === 'p2',
                                    $p2TeamName,
                                    $p1DisplayName,
                                    $matchUuid
                                );
                            }
                        } else {
                            // 1v1: original behaviour
                            $p1HeroId = $metaData['player1']['hero']['id'] ?? null;
                            $p2HeroId = $metaData['player2']['hero']['id'] ?? null;
                            
                            if ($p1UserId && $p1HeroId) {
                                $userModel->recordCombat(
                                    $p1UserId,
                                    $p1HeroId,
                                    $winnerId === 'p1',
                                    $p2HeroId,
                                    'multi'
                                );
                            }
                            
                            if ($p2UserId && $p2HeroId) {
                                $userModel->recordCombat(
                                    $p2UserId,
                                    $p2HeroId,
                                    $winnerId === 'p2',
                                    $p1HeroId,
                                    'multi'
                                );
                            }
                        }
                    }
                }
            }
            
            // Save
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($metaData, JSON_PRETTY_PRINT));
            flock($fp, LOCK_UN);
            fclose($fp);
            
            echo json_encode(['status' => 'ok']);
            break;
        
        // ===== SUBMIT FORCED SWITCH (5v5) =====
        case 'submit_forced_switch':
            $matchId = $_POST['match_id'] ?? null;
            $targetHeroIndex = $_POST['target_index'] ?? null;
            
            if (!$matchId || $targetHeroIndex === null) {
                throw new Exception("Données manquantes");
            }
            
            $matchFile = DATA_PATH . '/matches/' . $matchId . '.json';
            if (!file_exists($matchFile)) {
                throw new Exception("Match non trouvé");
            }
            
            // EXCLUSIVE LOCK
            $fp = fopen($matchFile, 'r+');
            if (!flock($fp, LOCK_EX)) {
                throw new Exception("Impossible de verrouiller le match");
            }
            
            $metaData = json_decode(stream_get_contents($fp), true);
            if (!$metaData) {
                flock($fp, LOCK_UN);
                fclose($fp);
                throw new Exception("Impossible de décoder le match JSON");
            }
            
            // Determine the role
            $isP1 = ($metaData['player1']['session'] === $sessionId);
            $isP2 = ($metaData['player2']['session'] === $sessionId);
            
            if (!$isP1 && !$isP2) {
                flock($fp, LOCK_UN);
                fclose($fp);
                throw new Exception("Vous n'êtes pas un joueur de ce match");
            }
            
            $playerNum = $isP1 ? 1 : 2;
            
            // Load the combat
            $stateFile = DATA_PATH . '/matches/' . $matchId . '.state';
            $multiCombat = MultiCombat::load($stateFile);
            
            if (!$multiCombat || !($multiCombat instanceof TeamCombat)) {
                throw new Exception("Pas de combat d'équipe trouvé");
            }
            
            // Perform the forced switch
            $targetHeroIndex = (int)$targetHeroIndex;
            if (!$multiCombat->performForcedSwitch($playerNum, $targetHeroIndex)) {
                throw new Exception("Switch obligatoire impossible (héros mort ou index invalide)");
            }
            
            // Save the state
            if (!$multiCombat->save($stateFile)) {
                throw new Exception("Impossible de sauvegarder l'état du combat");
            }
            
            // Save the metadata
            rewind($fp);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($metaData));
            flock($fp, LOCK_UN);
            fclose($fp);
            
            echo json_encode(['status' => 'ok']);
            break;
        
        default:
            throw new Exception("Action inconnue: " . $action);
    }

} catch (Exception $e) {
    http_response_code(400);
    error_log("API ERROR: " . $e->getMessage() . " - " . $e->getTraceAsString());
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

// ===== HELPER FUNCTIONS =====

/**
 * Generate a random action for the bot
 * @param array $metaData Match data
 * @param string $botRole 'p1' or 'p2' - the bot's role
 */
function generateBotMove($metaData, $botRole = 'p2') {
    $botPlayerKey = $botRole === 'p1' ? 'player1' : 'player2';
    $botPlayer = $metaData[$botPlayerKey];
    
    // 5v5: load the combat to get the active hero's real actions
    if ($metaData['mode'] === '5v5') {
        $matchId = $metaData['id'] ?? null;
        $stateFile = DATA_PATH . '/matches/' . $matchId . '.state';
        
        if ($matchId && file_exists($stateFile)) {
            $combat = MultiCombat::load($stateFile);
            if ($combat && $combat instanceof TeamCombat) {
                // The bot's active hero
                $botChar = $botRole === 'p1' ? $combat->getPlayer() : $combat->getEnemy();
                $allActions = $botChar->getAllActions();
                
                // Keep usable actions (with PP left)
                $usableActions = [];
                foreach ($allActions as $key => $action) {
                    if ($botChar->canUseAction($key)) {
                        $usableActions[] = $key;
                    }
                }
                
                // Sometimes switch (20% chance when more than one hero is alive)
                if (rand(1, 100) <= 20) {
                    $team = $botRole === 'p1' ? $combat->getPlayer1Team() : $combat->getPlayer2Team();
                    $currentIdx = $botRole === 'p1' ? $combat->getCurrentPlayer1Index() : $combat->getCurrentPlayer2Index();
                    foreach ($team as $idx => $hero) {
                        if ($idx !== $currentIdx && !$hero->isDead()) {
                            return 'switch:' . $idx;
                        }
                    }
                }
                
                // Pick a random usable action
                if (!empty($usableActions)) {
                    return $usableActions[array_rand($usableActions)];
                }
                
                return 'attack'; // Fallback
            }
        }
        
        // Fallback when the combat cannot be loaded
        return 'attack';
    }
    
    // Classic 1v1: load the real actions too
    $matchId = $metaData['id'] ?? null;
    $stateFile = DATA_PATH . '/matches/' . $matchId . '.state';
    
    if ($matchId && file_exists($stateFile)) {
        $combat = MultiCombat::load($stateFile);
        if ($combat) {
            $botChar = $botRole === 'p1' ? $combat->getPlayer() : $combat->getEnemy();
            $allActions = $botChar->getAllActions();
            
            $usableActions = [];
            foreach ($allActions as $key => $action) {
                if ($botChar->canUseAction($key)) {
                    $usableActions[] = $key;
                }
            }
            
            if (!empty($usableActions)) {
                // Simple AI: prefer healing below 30% HP
                $healthPct = $botChar->getPv() / $botChar->getBasePv();
                if ($healthPct < 0.3 && in_array('heal', $usableActions)) {
                    return 'heal';
                }
                
                return $usableActions[array_rand($usableActions)];
            }
        }
    }
    
    return 'attack'; // Fallback
}

