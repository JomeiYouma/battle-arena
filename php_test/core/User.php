<?php
/** USER - Users and statistics */

class User {
    private PDO $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function register(string $username, string $email, string $password): array {
        // Validation
        if (strlen($username) < 3 || strlen($username) > 50) {
            return ['success' => false, 'error' => 'Le pseudo doit faire entre 3 et 50 caractères'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Email invalide'];
        }
        if (strlen($password) < 6) {
            return ['success' => false, 'error' => 'Le mot de passe doit faire au moins 6 caractères'];
        }
        
        // Check whether the username or email is already taken
        $stmt = $this->db->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            return ['success' => false, 'error' => 'Ce pseudo ou email est déjà utilisé'];
        }
        
        // Create the user
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
        
        try {
            $stmt->execute([$username, $email, $hash]);
            return ['success' => true, 'user_id' => $this->db->lastInsertId()];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Erreur lors de la création du compte'];
        }
    }
    
    /**
     * Log a user in
     */
    public function login(string $email, string $password): array {
        $stmt = $this->db->prepare('SELECT id, username, password_hash, is_admin FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($password, $user->password_hash)) {
            return ['success' => false, 'error' => 'Email ou mot de passe incorrect'];
        }
        
        // Store in the session
        $_SESSION['user_id'] = $user->id;
        $_SESSION['username'] = $user->username;
        $_SESSION['is_admin'] = (int)$user->is_admin;
        
        return ['success' => true, 'user' => ['id' => $user->id, 'username' => $user->username, 'is_admin' => $user->is_admin]];
    }
    
    /**
     * Log out
     */
    public static function logout(): void {
        unset($_SESSION['user_id']);
        unset($_SESSION['username']);
        unset($_SESSION['is_admin']);
    }
    
    /**
     * Is a user logged in?
     */
    public static function isLoggedIn(): bool {
        return isset($_SESSION['user_id']);
    }
    
    /**
     * ID of the logged-in user
     */
    public static function getCurrentUserId(): ?int {
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * Username of the logged-in user
     */
    public static function getCurrentUsername(): ?string {
        return $_SESSION['username'] ?? null;
    }
    
    /**
     * Is the logged-in user an admin?
     */
    public static function isAdmin(): bool {
        return isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1;
    }
    
    /**
     * Record a fight
     */
    public function recordCombat(int $userId, string $heroId, bool $victory, ?string $opponentHeroId = null, string $mode = 'single'): bool {
        $stmt = $this->db->prepare(
            'INSERT INTO combat_stats (user_id, hero_id, victory, opponent_hero_id, game_mode) VALUES (?, ?, ?, ?, ?)'
        );
        return $stmt->execute([$userId, $heroId, (int)$victory, $opponentHeroId, $mode]);
    }
    
    /**
     * Record a 5v5 fight for every hero of the team
     * @param int $userId User ID
     * @param array $heroIds Team hero_ids (deduplicated)
     * @param bool $victory Win or loss
     * @param string $teamName Name of the team used
     * @param string $opponentName Opponent name
     * @param string $matchUuid Match UUID used to group stats
     */
    public function recordTeamCombat(int $userId, array $heroIds, bool $victory, string $teamName, string $opponentName, string $matchUuid): bool {
        // Drop duplicate heroes
        $uniqueHeroIds = array_unique($heroIds);
        
        $stmt = $this->db->prepare(
            'INSERT INTO combat_stats (user_id, hero_id, victory, game_mode, team_name, opponent_name, match_uuid) 
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        
        $success = true;
        foreach ($uniqueHeroIds as $heroId) {
            if (!$stmt->execute([$userId, $heroId, (int)$victory, '5v5', $teamName, $opponentName, $matchUuid])) {
                $success = false;
            }
        }
        
        return $success;
    }
    
    /**
     * Global statistics
     */
    public function getGlobalStats(int $userId, ?string $gameMode = null): array {
        $sql = '
            SELECT 
                COUNT(*) as total,
                SUM(victory) as wins,
                COUNT(*) - SUM(victory) as losses
            FROM combat_stats 
            WHERE user_id = ?
        ';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $stats = $stmt->fetch();
        
        $total = (int)($stats->total ?? 0);
        $wins = (int)($stats->wins ?? 0);
        
        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $total - $wins,
            'ratio' => $total > 0 ? round(($wins / $total) * 100, 1) : 0
        ];
    }
    
    /**
     * Global 1v1 statistics (excludes 5v5)
     */
    public function get1v1GlobalStats(int $userId): array {
        $stmt = $this->db->prepare('
            SELECT 
                COUNT(*) as total,
                SUM(victory) as wins,
                COUNT(*) - SUM(victory) as losses
            FROM combat_stats 
            WHERE user_id = ? AND game_mode != ?
        ');
        $stmt->execute([$userId, '5v5']);
        $stats = $stmt->fetch();
        
        $total = (int)($stats->total ?? 0);
        $wins = (int)($stats->wins ?? 0);
        
        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $total - $wins,
            'ratio' => $total > 0 ? round(($wins / $total) * 100, 1) : 0
        ];
    }
    
    /**
     * Detailed statistics per game mode
     */
    public function getStatsByMode(int $userId): array {
        $stmt = $this->db->prepare('
            SELECT 
                game_mode,
                COUNT(*) as total,
                SUM(victory) as wins,
                COUNT(*) - SUM(victory) as losses
            FROM combat_stats 
            WHERE user_id = ?
            GROUP BY game_mode
        ');
        $stmt->execute([$userId]);
        $results = $stmt->fetchAll();
        
        $statsByMode = [];
        foreach ($results as $row) {
            $total = (int)($row->total ?? 0);
            $wins = (int)($row->wins ?? 0);
            $statsByMode[$row->game_mode] = [
                'total' => $total,
                'wins' => $wins,
                'losses' => $total - $wins,
                'ratio' => $total > 0 ? round(($wins / $total) * 100, 1) : 0
            ];
        }
        
        return $statsByMode;
    }
    
    /**
     * Most played characters
     */
    public function getMostPlayedHeroes(int $userId, int $limit = 3, ?string $gameMode = null, bool $exclude5v5 = false): array {
        $sql = '
            SELECT 
                hero_id,
                COUNT(*) as games,
                SUM(victory) as wins
            FROM combat_stats 
            WHERE user_id = ?';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        if ($exclude5v5) {
            $sql .= ' AND game_mode != ?';
            $params[] = '5v5';
        }
        
        $sql .= ' GROUP BY hero_id ORDER BY games DESC LIMIT ?';
        $params[] = $limit;
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Per-hero statistics
     */
    public function getHeroStats(int $userId, ?string $gameMode = null, bool $exclude5v5 = false): array {
        $sql = '
            SELECT 
                hero_id,
                COUNT(*) as games,
                SUM(victory) as wins,
                COUNT(*) - SUM(victory) as losses
            FROM combat_stats 
            WHERE user_id = ?';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        if ($exclude5v5) {
            $sql .= ' AND game_mode != ?';
            $params[] = '5v5';
        }
        
        $sql .= ' GROUP BY hero_id ORDER BY games DESC';
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Recent fight history
     */
    public function getRecentCombats(int $userId, int $limit = 10, ?string $gameMode = null, bool $exclude5v5 = false): array {
        $sql = '
            SELECT 
                hero_id,
                victory,
                opponent_hero_id,
                game_mode,
                played_at
            FROM combat_stats 
            WHERE user_id = ?';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        if ($exclude5v5) {
            $sql .= ' AND game_mode != ?';
            $params[] = '5v5';
        }
        
        $sql .= ' ORDER BY played_at DESC LIMIT ?';
        $params[] = $limit;
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Detailed 5v5 statistics
     */
    public function get5v5Stats(int $userId): array {
        // Global 5v5 stats (counted per match, not per hero)
        $globalStats = $this->get5v5GlobalStats($userId);
        
        // Most played heroes in 5v5
        $mostPlayed = $this->getMostPlayedHeroes($userId, 5, '5v5');
        
        // Per-hero 5v5 stats
        $heroStats = $this->getHeroStats($userId, '5v5');
        
        // Recent 5v5 history (grouped by match)
        $recentCombats = $this->getRecent5v5Matches($userId, 10);
        
        // Current streak (consecutive wins/losses)
        $streak = $this->get5v5Streak($userId);
        
        return [
            'global' => $globalStats,
            'mostPlayed' => $mostPlayed,
            'heroStats' => $heroStats,
            'recentCombats' => $recentCombats,
            'streak' => $streak
        ];
    }
    
    /**
     * Global 5v5 stats (counted per match, not per hero)
     */
    public function get5v5GlobalStats(int $userId): array {
        // Count unique matches via match_uuid
        $stmt = $this->db->prepare('
            SELECT 
                COUNT(DISTINCT match_uuid) as total,
                SUM(CASE WHEN victory = 1 THEN 1 ELSE 0 END) as wins_raw
            FROM combat_stats 
            WHERE user_id = ? AND game_mode = ?
        ');
        $stmt->execute([$userId, '5v5']);
        $rawStats = $stmt->fetch();
        
        // Older rows without match_uuid are counted one by one
        $stmtOld = $this->db->prepare('
            SELECT 
                COUNT(*) as total,
                SUM(victory) as wins
            FROM combat_stats 
            WHERE user_id = ? AND game_mode = ? AND match_uuid IS NULL
        ');
        $stmtOld->execute([$userId, '5v5']);
        $oldStats = $stmtOld->fetch();
        
        // Newer rows with match_uuid are counted per match
        $stmtNew = $this->db->prepare('
            SELECT 
                COUNT(DISTINCT match_uuid) as total,
                COUNT(DISTINCT CASE WHEN victory = 1 THEN match_uuid END) as wins
            FROM combat_stats 
            WHERE user_id = ? AND game_mode = ? AND match_uuid IS NOT NULL
        ');
        $stmtNew->execute([$userId, '5v5']);
        $newStats = $stmtNew->fetch();
        
        $total = (int)($oldStats->total ?? 0) + (int)($newStats->total ?? 0);
        $wins = (int)($oldStats->wins ?? 0) + (int)($newStats->wins ?? 0);
        
        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $total - $wins,
            'ratio' => $total > 0 ? round(($wins / $total) * 100, 1) : 0
        ];
    }
    
    /**
     * Recent 5v5 history (grouped by match, with team_name and opponent_name)
     */
    public function getRecent5v5Matches(int $userId, int $limit = 10): array {
        $stmt = $this->db->prepare('
            SELECT 
                match_uuid,
                team_name,
                opponent_name,
                victory,
                played_at,
                GROUP_CONCAT(DISTINCT hero_id) as heroes_used
            FROM combat_stats 
            WHERE user_id = ? AND game_mode = ?
            GROUP BY COALESCE(match_uuid, id), team_name, opponent_name, victory, played_at
            ORDER BY played_at DESC
            LIMIT ?
        ');
        $stmt->execute([$userId, '5v5', $limit]);
        return $stmt->fetchAll();
    }
    
    /**
     * Current 5v5 streak (per match)
     */
    public function get5v5Streak(int $userId): array {
        $stmt = $this->db->prepare('
            SELECT victory, match_uuid
            FROM combat_stats 
            WHERE user_id = ? AND game_mode = ?
            GROUP BY COALESCE(match_uuid, id), victory
            ORDER BY MAX(played_at) DESC
            LIMIT 20
        ');
        $stmt->execute([$userId, '5v5']);
        $results = $stmt->fetchAll();
        
        if (empty($results)) {
            return ['type' => 'none', 'count' => 0];
        }
        
        $firstResult = (bool)$results[0]->victory;
        $streak = 0;
        
        foreach ($results as $row) {
            if ((bool)$row->victory === $firstResult) {
                $streak++;
            } else {
                break;
            }
        }
        
        return [
            'type' => $firstResult ? 'win' : 'loss',
            'count' => $streak
        ];
    }
    
    /**
     * Compute the current streak (consecutive wins/losses)
     */
    public function getCurrentStreak(int $userId, ?string $gameMode = null): array {
        $sql = '
            SELECT victory
            FROM combat_stats 
            WHERE user_id = ?';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        $sql .= ' ORDER BY played_at DESC LIMIT 20';
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
        
        if (empty($results)) {
            return ['type' => 'none', 'count' => 0];
        }
        
        $firstResult = (bool)$results[0]->victory;
        $streak = 0;
        
        foreach ($results as $row) {
            if ((bool)$row->victory === $firstResult) {
                $streak++;
            } else {
                break;
            }
        }
        
        return [
            'type' => $firstResult ? 'win' : 'loss',
            'count' => $streak
        ];
    }
    
    /**
     * Best hero by win rate (minimum number of games)
     */
    public function getBestHeroByWinrate(int $userId, ?string $gameMode = null, int $minGames = 3): ?array {
        $sql = '
            SELECT 
                hero_id,
                COUNT(*) as games,
                SUM(victory) as wins,
                (SUM(victory) * 100.0 / COUNT(*)) as winrate
            FROM combat_stats 
            WHERE user_id = ?';
        $params = [$userId];
        
        if ($gameMode !== null) {
            $sql .= ' AND game_mode = ?';
            $params[] = $gameMode;
        }
        
        $sql .= ' GROUP BY hero_id HAVING games >= ? ORDER BY winrate DESC, games DESC LIMIT 1';
        $params[] = $minGames;
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result ?: null;
    }

    public function getLeaderboard(int $limit = 20): array {
        $sql = '
            SELECT 
                u.id,
                u.username,
                COUNT(cs.id) as total_games,
                SUM(cs.victory) as wins,
                COUNT(cs.id) - SUM(cs.victory) as losses,
                ROUND(SUM(cs.victory) * 100.0 / NULLIF(COUNT(cs.id), 0), 1) as winrate
            FROM users u
            INNER JOIN combat_stats cs ON u.id = cs.user_id
            GROUP BY u.id, u.username
            HAVING total_games >= 1
            ORDER BY wins DESC, winrate DESC, total_games DESC
            LIMIT ?
        ';
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$limit]);
        $leaderboard = $stmt->fetchAll();
        
        foreach ($leaderboard as $player) {
            $mostPlayed = $this->getMostPlayedHeroes((int)$player->id, 1);
            $player->main_hero = !empty($mostPlayed) ? $mostPlayed[0]->hero_id : null;
        }
        
        return $leaderboard;
    }
}
