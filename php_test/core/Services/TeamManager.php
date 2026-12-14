<?php
/** TEAMMANAGER - 5v5 team management service */

require_once __DIR__ . '/../Database.php';

class TeamManager {
    private PDO $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance();
    }

    public function createTeam(int $userId, string $teamName, string $description = ''): ?int {
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO teams (user_id, team_name, description, is_active)
                VALUES (?, ?, ?, 1)
            ');
            
            $stmt->execute([$userId, $teamName, $description]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("TeamManager::createTeam error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get all teams of a user
     * 
     * @param int $userId User ID
     * @param bool $includeInactive Include inactive teams
     * @return array Teams with their member count
     */
    public function getTeamsByUser(int $userId, bool $includeInactive = false): array {
        try {
            $sql = '
                SELECT 
                    t.id,
                    t.team_name,
                    t.description,
                    t.is_active,
                    t.created_at,
                    COUNT(tm.id) as member_count
                FROM teams t
                LEFT JOIN team_members tm ON t.id = tm.team_id
                WHERE t.user_id = ?
            ';
            
            if (!$includeInactive) {
                $sql .= ' AND t.is_active = 1';
            }
            
            $sql .= ' GROUP BY t.id ORDER BY t.created_at DESC';
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$userId]);
            $results = $stmt->fetchAll();
            
            // Convert objects to arrays
            $teams = [];
            foreach ($results as $row) {
                $teams[] = [
                    'id' => $row->id,
                    'team_name' => $row->team_name,
                    'description' => $row->description,
                    'is_active' => $row->is_active,
                    'hero_count' => $row->member_count
                ];
            }
            return $teams;
        } catch (PDOException $e) {
            error_log("TeamManager::getTeamsByUser error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get a team by ID with all its members
     * 
     * @param int $teamId Team ID
     * @return array|null Team data with members, or null if not found
     */
    public function getTeamById(int $teamId): ?array {
        try {
            $stmt = $this->pdo->prepare('
                SELECT id, user_id, team_name, description, is_active, created_at
                FROM teams
                WHERE id = ?
            ');
            
            $stmt->execute([$teamId]);
            $team = $stmt->fetch();
            
            if (!$team) {
                return null;
            }

            // Convert to array and add members
            $teamArray = [
                'id' => $team->id,
                'user_id' => $team->user_id,
                'team_name' => $team->team_name,
                'description' => $team->description,
                'is_active' => $team->is_active,
                'created_at' => $team->created_at
            ];
            $teamArray['members'] = $this->getTeamMembers($teamId);
            $teamArray['member_count'] = count($teamArray['members']);
            
            return $teamArray;
        } catch (PDOException $e) {
            error_log("TeamManager::getTeamById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Update a team's details
     * 
     * @param int $teamId Team ID
     * @param array $updates Fields to update: ['team_name', 'description', 'is_active']
     * @return bool Whether the operation succeeded
     */
    public function updateTeam(int $teamId, array $updates): bool {
        try {
            $allowedFields = ['team_name', 'description', 'is_active'];
            $setClause = [];
            $values = [];

            foreach ($allowedFields as $field) {
                if (isset($updates[$field])) {
                    $setClause[] = "$field = ?";
                    $values[] = $updates[$field];
                }
            }

            if (empty($setClause)) {
                return false;
            }

            $values[] = $teamId;
            $sql = 'UPDATE teams SET ' . implode(', ', $setClause) . ', updated_at = NOW() WHERE id = ?';
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($values);
        } catch (PDOException $e) {
            error_log("TeamManager::updateTeam error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a team
     * 
     * @param int $teamId Team ID
     * @return bool Whether the operation succeeded
     */
    public function deleteTeam(int $teamId): bool {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM teams WHERE id = ?');
            return $stmt->execute([$teamId]);
        } catch (PDOException $e) {
            error_log("TeamManager::deleteTeam error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Enable/disable a team
     * 
     * @param int $teamId Team ID
     * @param bool $active Desired state
     * @return bool Whether the operation succeeded
     */
    public function setTeamActive(int $teamId, bool $active): bool {
        return $this->updateTeam($teamId, ['is_active' => $active ? 1 : 0]);
    }

    // ============================================
    // TEAM MEMBERS (HEROES)
    // ============================================

    /**
     * Get all members of a team (sorted by position)
     * 
     * @param int $teamId Team ID
     * @return array Heroes with their positions
     */
    public function getTeamMembers(int $teamId): array {
        try {
            $stmt = $this->pdo->prepare('
                SELECT 
                    tm.id,
                    tm.position,
                    tm.hero_id,
                    tm.blessing_id,
                    h.id as hero_db_id,
                    h.hero_id as hero_code,
                    h.name,
                    h.type,
                    h.pv,
                    h.atk,
                    h.def,
                    h.speed,
                    h.image_p1,
                    h.image_p2,
                    h.description
                FROM team_members tm
                JOIN heroes h ON tm.hero_id = h.hero_id
                WHERE tm.team_id = ?
                ORDER BY tm.position ASC
            ');
            
            $stmt->execute([$teamId]);
            $results = $stmt->fetchAll();
            
            // Convert objects to arrays for compatibility
            $members = [];
            foreach ($results as $row) {
                $members[] = [
                    'id' => $row->id,
                    'position' => $row->position,
                    'hero_id' => $row->hero_id,
                    'blessing_id' => $row->blessing_id,
                    'hero_db_id' => $row->hero_db_id,
                    'hero_code' => $row->hero_code,
                    'name' => $row->name,
                    'type' => $row->type,
                    'pv' => $row->pv,
                    'atk' => $row->atk,
                    'def' => $row->def,
                    'speed' => $row->speed,
                    'image_p1' => $row->image_p1,
                    'image_p2' => $row->image_p2,
                    'description' => $row->description
                ];
            }
            return $members;
        } catch (PDOException $e) {
            error_log("TeamManager::getTeamMembers error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Put a hero at a team position
     * 
     * @param int $teamId Team ID
     * @param int $position Position (1-5)
     * @param int $heroId Hero ID
     * @param string|null $blessingId Blessing ID (optional)
     * @return bool Whether the operation succeeded
     */
    public function addMemberToTeam(int $teamId, int $position, string $heroId, ?string $blessingId = null): bool {
        // Validate the position
        if ($position < 1 || $position > 5) {
            return false;
        }

        try {
            // Make sure the hero exists (by hero_id string)
            $heroCheck = $this->pdo->prepare('SELECT id FROM heroes WHERE hero_id = ?');
            $heroCheck->execute([$heroId]);
            
            if (!$heroCheck->fetch()) {
                error_log("TeamManager::addMemberToTeam - Hero not found: $heroId");
                return false;
            }

            // Insert or update (stores the hero_id string)
            $stmt = $this->pdo->prepare('
                INSERT INTO team_members (team_id, position, hero_id, blessing_id)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    hero_id = VALUES(hero_id),
                    blessing_id = VALUES(blessing_id),
                    created_at = NOW()
            ');
            
            return $stmt->execute([$teamId, $position, $heroId, $blessingId]);
        } catch (PDOException $e) {
            error_log("TeamManager::addMemberToTeam error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove the hero at a position
     * 
     * @param int $teamId Team ID
     * @param int $position Position to clear
     * @return bool Whether the operation succeeded
     */
    public function removeMemberFromTeam(int $teamId, int $position): bool {
        try {
            $stmt = $this->pdo->prepare('
                DELETE FROM team_members
                WHERE team_id = ? AND position = ?
            ');
            
            return $stmt->execute([$teamId, $position]);
        } catch (PDOException $e) {
            error_log("TeamManager::removeMemberFromTeam error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update a team member (hero or blessing)
     * 
     * @param int $teamId Team ID
     * @param int $position Position
     * @param int $heroId New hero ID
     * @param string|null $blessingId New blessing ID
     * @return bool Whether the operation succeeded
     */
    public function updateTeamMember(int $teamId, int $position, int $heroId, ?string $blessingId = null): bool {
        try {
            // Make sure the hero exists
            $heroCheck = $this->pdo->prepare('SELECT id FROM heroes WHERE id = ?');
            $heroCheck->execute([$heroId]);
            
            if (!$heroCheck->fetch()) {
                error_log("TeamManager::updateTeamMember - Hero not found: $heroId");
                return false;
            }

            $stmt = $this->pdo->prepare('
                UPDATE team_members
                SET hero_id = ?, blessing_id = ?
                WHERE team_id = ? AND position = ?
            ');
            
            return $stmt->execute([$heroId, $blessingId, $teamId, $position]);
        } catch (PDOException $e) {
            error_log("TeamManager::updateTeamMember error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check whether a team is complete (5 heroes)
     * 
     * @param int $teamId Team ID
     * @return bool True if the team has 5 heroes
     */
    public function isTeamComplete(int $teamId): bool {
        try {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*) as count FROM team_members WHERE team_id = ?
            ');
            
            $stmt->execute([$teamId]);
            $result = $stmt->fetch();
            
            return $result->count == 5;
        } catch (PDOException $e) {
            error_log("TeamManager::isTeamComplete error: " . $e->getMessage());
            return false;
        }
    }

    // ============================================
    // 5V5 COMBAT STATE
    // ============================================

    /**
     * Save team state during a fight
     * 
     * @param string $matchId Unique match ID
     * @param array $player1TeamData Serialised state of team 1
     * @param array $player2TeamData Serialised state of team 2
     * @param int $player1CurrentIdx P1 active hero index
     * @param int $player2CurrentIdx P2 active hero index
     * @return bool Whether the operation succeeded
     */
    public function saveTeamCombatState(
        string $matchId,
        array $player1TeamData,
        array $player2TeamData,
        int $player1CurrentIdx = 0,
        int $player2CurrentIdx = 0
    ): bool {
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO team_combat_state 
                (match_id, player1_team_data, player2_team_data, player1_current_idx, player2_current_idx, turn_number)
                VALUES (?, ?, ?, ?, ?, 1)
                ON DUPLICATE KEY UPDATE
                    player1_team_data = VALUES(player1_team_data),
                    player2_team_data = VALUES(player2_team_data),
                    player1_current_idx = VALUES(player1_current_idx),
                    player2_current_idx = VALUES(player2_current_idx),
                    updated_at = NOW()
            ');
            
            return $stmt->execute([
                $matchId,
                json_encode($player1TeamData),
                json_encode($player2TeamData),
                $player1CurrentIdx,
                $player2CurrentIdx
            ]);
        } catch (PDOException $e) {
            error_log("TeamManager::saveTeamCombatState error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get a team fight's state
     * 
     * @param string $matchId Unique match ID
     * @return array|null Combat state with all serialised data
     */
    public function getTeamCombatState(string $matchId): ?array {
        try {
            $stmt = $this->pdo->prepare('
                SELECT 
                    match_id,
                    JSON_UNQUOTE(player1_team_data) as player1_team_data,
                    JSON_UNQUOTE(player2_team_data) as player2_team_data,
                    player1_current_idx,
                    player2_current_idx,
                    turn_number,
                    created_at,
                    updated_at
                FROM team_combat_state
                WHERE match_id = ?
            ');
            
            $stmt->execute([$matchId]);
            $row = $stmt->fetch();
            
            if ($row) {
                // Convert to array and decode the JSON columns
                $result = [
                    'player1_team_data' => json_decode($row->player1_team_data, true),
                    'player2_team_data' => json_decode($row->player2_team_data, true),
                    'player1_current_idx' => $row->player1_current_idx,
                    'player2_current_idx' => $row->player2_current_idx,
                    'turn_number' => $row->turn_number,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at
                ];
                return $result;
            }
            
            return null;
        } catch (PDOException $e) {
            error_log("TeamManager::getTeamCombatState error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Update a player's active hero index
     * 
     * @param string $matchId Match ID
     * @param int $playerNum Player number (1 or 2)
     * @param int $heroIndex New hero index (0-4)
     * @return bool Whether the operation succeeded
     */
    public function updateCurrentHeroIndex(string $matchId, int $playerNum, int $heroIndex): bool {
        if ($playerNum !== 1 && $playerNum !== 2 || $heroIndex < 0 || $heroIndex > 4) {
            return false;
        }

        try {
            $column = $playerNum === 1 ? 'player1_current_idx' : 'player2_current_idx';
            $sql = "UPDATE team_combat_state SET $column = ?, updated_at = NOW() WHERE match_id = ?";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$heroIndex, $matchId]);
        } catch (PDOException $e) {
            error_log("TeamManager::updateCurrentHeroIndex error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Clear the state of a finished fight
     * 
     * @param string $matchId Match ID
     * @return bool Whether the operation succeeded
     */
    public function clearTeamCombatState(string $matchId): bool {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM team_combat_state WHERE match_id = ?');
            return $stmt->execute([$matchId]);
        } catch (PDOException $e) {
            error_log("TeamManager::clearTeamCombatState error: " . $e->getMessage());
            return false;
        }
    }

    // ============================================
    // UTILITIES
    // ============================================

    /**
     * Check that the user owns this team
     * 
     * @param int $userId User ID
     * @param int $teamId Team ID
     * @return bool True if the user owns the team
     */
    public function userOwnsTeam(int $userId, int $teamId): bool {
        try {
            $stmt = $this->pdo->prepare('
                SELECT id FROM teams WHERE id = ? AND user_id = ?
            ');
            
            $stmt->execute([$teamId, $userId]);
            return $stmt->fetch() !== false;
        } catch (PDOException $e) {
            error_log("TeamManager::userOwnsTeam error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count the user's teams
     * 
     * @param int $userId User ID
     * @return int Number of teams
     */
    public function countUserTeams(int $userId): int {
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) as count FROM teams WHERE user_id = ?');
            $stmt->execute([$userId]);
            $result = $stmt->fetch();
            
            return (int) $result->count;
        } catch (PDOException $e) {
            error_log("TeamManager::countUserTeams error: " . $e->getMessage());
            return 0;
        }
    }
}
