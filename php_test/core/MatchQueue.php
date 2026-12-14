<?php
/** MATCHQUEUE - Database-backed multiplayer matchmaking queue */

require_once __DIR__ . '/Database.php';

class MatchQueue {
    private PDO $db;
    private string $matchesDir;
    private int $timeoutSeconds = 30;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->matchesDir = __DIR__ . '/../data/matches/';
        
        if (!file_exists($this->matchesDir)) {
            mkdir($this->matchesDir, 0777, true);
        }
    }

    /**
     * Add a player to the queue, or find an existing match
     */
    public function findMatch($sessionId, $heroData, $displayName = null, $userId = null, $blessingId = null) {
        $displayName = $displayName ?? $heroData['name'];
        $now = time();
        
        // 1. Purge expired entries
        $this->cleanExpiredEntries();
        
        // 2. Already in the queue? Refresh the timestamp
        $stmt = $this->db->prepare("SELECT id FROM match_queue WHERE session_id = :session_id");
        $stmt->execute(['session_id' => $sessionId]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // Heartbeat update
            $stmt = $this->db->prepare("UPDATE match_queue SET joined_at = NOW() WHERE session_id = :session_id");
            $stmt->execute(['session_id' => $sessionId]);
        }
        
        // 3. Look for an opponent (the first entry that is not us)
        $stmt = $this->db->prepare("
            SELECT * FROM match_queue 
            WHERE session_id != :session_id 
            ORDER BY joined_at ASC 
            LIMIT 1
        ");
        $stmt->execute(['session_id' => $sessionId]);
        $opponent = $stmt->fetch();
        
        if ($opponent) {
            // MATCH FOUND
            $opponentHeroData = json_decode($opponent->hero_data, true);
            
            // Remove the opponent from the queue
            $stmt = $this->db->prepare("DELETE FROM match_queue WHERE id = :id");
            $stmt->execute(['id' => $opponent->id]);
            
            // Remove the current player from the queue
            $stmt = $this->db->prepare("DELETE FROM match_queue WHERE session_id = :session_id");
            $stmt->execute(['session_id' => $sessionId]);
            
            // Create the match file
            $matchId = uniqid('match_');
            $matchData = [
                'id' => $matchId,
                'created_at' => $now,
                'status' => 'active',
                'mode' => 'pvp',
                'turn' => 1,
                'player1' => [
                    'session' => $opponent->session_id,
                    'hero' => $opponentHeroData,
                    'display_name' => $opponent->display_name,
                    'user_id' => $opponent->user_id,
                    'hp' => $opponentHeroData['pv'],
                    'max_hp' => $opponentHeroData['pv'],
                    'blessing_id' => $opponent->blessing_id,
                    'last_poll' => $now
                ],
                'player2' => [
                    'session' => $sessionId,
                    'hero' => $heroData,
                    'display_name' => $displayName,
                    'user_id' => $userId,
                    'hp' => $heroData['pv'],
                    'max_hp' => $heroData['pv'],
                    'blessing_id' => $blessingId,
                    'last_poll' => $now
                ],
                'logs' => ["Le combat commence !"],
                'current_turn_actions' => [],
                'last_update' => $now
            ];

            file_put_contents($this->matchesDir . $matchId . '.json', json_encode($matchData, JSON_PRETTY_PRINT));
            
            return ['status' => 'matched', 'matchId' => $matchId];
            
        } else {
            // NO OPPONENT: JOIN THE QUEUE
            if (!$existing) {
                $stmt = $this->db->prepare("
                    INSERT INTO match_queue (session_id, user_id, hero_data, display_name, blessing_id)
                    VALUES (:session_id, :user_id, :hero_data, :display_name, :blessing_id)
                ");
                $stmt->execute([
                    'session_id' => $sessionId,
                    'user_id' => $userId,
                    'hero_data' => json_encode($heroData),
                    'display_name' => $displayName,
                    'blessing_id' => $blessingId
                ]);
            }
            
            return ['status' => 'waiting'];
        }
    }

    /**
     * Check whether a match was created for this player
     */
    public function checkMatchStatus($sessionId) {
        $now = time();
        
        // 1. Scan match files for our session
        // Skip 5v5 matches (they use match_5v5_*)
        $files = glob($this->matchesDir . 'match_*.json');
        foreach ($files as $file) {
            // Skip 5v5 match files
            if (strpos(basename($file), 'match_5v5_') === 0) {
                continue;
            }
            
            $content = file_get_contents($file);
            if ($content) {
                $match = json_decode($content, true);
                if ($match && ($match['player1']['session'] === $sessionId || $match['player2']['session'] === $sessionId)) {
                    if ($match['status'] === 'active') {
                        $queueCount = $this->getQueueCount();
                        return ['status' => 'matched', 'matchId' => $match['id'], 'queue_count' => $queueCount];
                    }
                }
            }
        }
        
        // 2. Is the player still queued, and has the timeout elapsed?
        $stmt = $this->db->prepare("
            SELECT *, TIMESTAMPDIFF(SECOND, joined_at, NOW()) as time_in_queue 
            FROM match_queue 
            WHERE session_id = :session_id
        ");
        $stmt->execute(['session_id' => $sessionId]);
        $entry = $stmt->fetch();
        
        if ($entry) {
            $timeInQueue = (int)$entry->time_in_queue;
            
            if ($timeInQueue >= $this->timeoutSeconds) {
                // Create a match against a bot
                $matchId = uniqid('match_');
                $heroData = json_decode($entry->hero_data, true);
                
                // Pick a random enemy from the database
                require_once __DIR__ . '/Services/HeroManager.php';
                require_once __DIR__ . '/Models/Hero.php';
                $heroManager = new HeroManager();
                $allHeroes = $heroManager->getAll();
                $potentialEnemies = array_filter($allHeroes, function($h) use ($heroData) {
                    return $h->getHeroId() !== $heroData['id'];
                });
                $enemyHero = $potentialEnemies[array_rand($potentialEnemies)];
                $enemyData = $enemyHero->toArray();
                
                $matchData = [
                    'id' => $matchId,
                    'created_at' => $now,
                    'status' => 'active',
                    'turn' => 1,
                    'mode' => 'bot',
                    'player1' => [
                        'session' => $sessionId,
                        'hero' => $heroData,
                        'display_name' => $entry->display_name,
                        'hp' => $heroData['pv'],
                        'max_hp' => $heroData['pv'],
                        'blessing_id' => $entry->blessing_id,
                        'last_poll' => $now
                    ],
                    'player2' => [
                        'session' => 'bot_' . uniqid(),
                        'hero' => $enemyData,
                        'display_name' => $enemyData['name'] . ' (Bot)',
                        'hp' => $enemyData['pv'],
                        'max_hp' => $enemyData['pv'],
                        'is_bot' => true
                    ],
                    'logs' => ["Le bot arrive en renfort !"],
                    'last_update' => $now,
                    'current_turn_actions' => []
                ];
                
                file_put_contents($this->matchesDir . $matchId . '.json', json_encode($matchData, JSON_PRETTY_PRINT));
                
                // Remove from the queue
                $stmt = $this->db->prepare("DELETE FROM match_queue WHERE session_id = :session_id");
                $stmt->execute(['session_id' => $sessionId]);
                
                return ['status' => 'timeout', 'matchId' => $matchId, 'queue_count' => 0];
            }
            
            $queueCount = $this->getQueueCount();
            return ['status' => 'waiting', 'queue_count' => $queueCount];
        }
        
        return ['status' => 'waiting', 'queue_count' => $this->getQueueCount()];
    }
    
    /**
     * Number of queued players
     */
    public function getQueueCount(): int {
        $this->cleanExpiredEntries();
        
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM match_queue");
        $result = $stmt->fetch();
        
        return (int)$result->count;
    }
    
    /**
     * Remove a player from the queue
     */
    public function removeFromQueue($sessionId): void {
        $stmt = $this->db->prepare("DELETE FROM match_queue WHERE session_id = :session_id");
        $stmt->execute(['session_id' => $sessionId]);
    }
    
    /**
     * Purge expired entries (older than timeoutSeconds * 2)
     */
    private function cleanExpiredEntries(): void {
        $stmt = $this->db->prepare("
            DELETE FROM match_queue 
            WHERE TIMESTAMPDIFF(SECOND, joined_at, NOW()) > :timeout
        ");
        $stmt->execute(['timeout' => $this->timeoutSeconds * 2]);
    }
    
    /**
     * Empty the whole queue (debug)
     */
    public function clearQueue(): void {
        $this->db->exec("TRUNCATE TABLE match_queue");
    }
}
