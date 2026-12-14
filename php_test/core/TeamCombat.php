<?php
/** TEAMCOMBAT - 5v5 multiplayer team combat with hero switching */

require_once __DIR__ . '/MultiCombat.php';

class TeamCombat extends MultiCombat {
    // Full teams
    private array $player1Team = [];  // 5 Personnage objects
    private array $player2Team = [];
    
    // Active hero indexes
    private int $currentPlayer1Index = 0;
    private int $currentPlayer2Index = 0;
    
    // Switch bookkeeping
    private array $switchLogs = [];
    
    // Forced switch state after a hero dies
    private bool $player1NeedsForcedSwitch = false;
    private bool $player2NeedsForcedSwitch = false;

    public function __construct(array $player1Team, array $player2Team) {
        if (count($player1Team) !== 5 || count($player2Team) !== 5) {
            throw new Exception("Teams must contain exactly 5 heroes");
        }

        // Store the full teams
        $this->player1Team = $player1Team;
        $this->player2Team = $player2Team;

        // Initialise the parent combat with each team's first hero
        parent::__construct($player1Team[0], $player2Team[0]);

        // Cross-reference opponents for passives
        $this->setupOpponentReferences();

        // Log the start of the team fight
        $this->logs[] = "🏆 COMBAT D'ÉQUIPE 5v5";
        $this->logs[] = "⚔️ Équipe 1: " . implode(", ", array_map(fn($h) => $h->getName(), $player1Team));
        $this->logs[] = "⚔️ Équipe 2: " . implode(", ", array_map(fn($h) => $h->getName(), $player2Team));
    }

    private function setupOpponentReferences(): void {
        // Player 1's current opponent = Player 2's current hero
        // Player 2's current opponent = Player 1's current hero
        $this->player1Team[0]->setCurrentOpponent($this->player2Team[0]);
        $this->player2Team[0]->setCurrentOpponent($this->player1Team[0]);
    }

    // ============================================
    // FACTORY METHOD
    // ============================================

    /**
     * Create a team combat from JSON match data
     * 
     * @param array $p1Data Player 1 data with 'team_id' or a 'heroes' array
     * @param array $p2Data Player 2 data with 'team_id' or a 'heroes' array
     * @return TeamCombat|null null if the combat cannot be created
     */
    public static function create($p1Data, $p2Data): ?TeamCombat {
        try {
            // Get heroes from the data
            $p1Heroes = $p1Data['heroes'] ?? null;
            $p2Heroes = $p2Data['heroes'] ?? null;
            
            if (!$p1Heroes || !$p2Heroes || count($p1Heroes) !== 5 || count($p2Heroes) !== 5) {
                return null;
            }
            
            // Team-wide blessing (fallback when a hero has no blessing of its own)
            $p1GlobalBlessing = $p1Data['blessing_id'] ?? null;
            $p2GlobalBlessing = $p2Data['blessing_id'] ?? null;
            
            // Build a Personnage object for each hero
            // Priority: hero blessing > team-wide blessing
            $team1 = [];
            foreach ($p1Heroes as $heroData) {
                $blessingId = $heroData['blessing_id'] ?? $p1GlobalBlessing;
                $team1[] = self::createHeroFromData($heroData, $blessingId);
            }
            
            $team2 = [];
            foreach ($p2Heroes as $heroData) {
                $blessingId = $heroData['blessing_id'] ?? $p2GlobalBlessing;
                $team2[] = self::createHeroFromData($heroData, $blessingId);
            }
            
            return new TeamCombat($team1, $team2);
        } catch (Exception $e) {
            error_log("TeamCombat::create error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Build a Personnage object from hero data
     * (Same logic as MultiCombat)
     */
    private static function createHeroFromData($heroData, $blessingId = null): Personnage {
        $type = $heroData['type'];
        
        // Hero types are the actual class names
        $heroClass = $type;
        
        $fullClassName = '\\' . $heroClass;
        
        if (!class_exists($fullClassName)) {
            $heroFile = __DIR__ . '/heroes/' . $type . '.php';
            if (file_exists($heroFile)) {
                require_once $heroFile;
            }
            
            if (!class_exists($fullClassName)) {
                throw new Exception("Hero class not found: $fullClassName (file: $heroFile)");
            }
        }
        
        $hero = new $fullClassName(
            $heroData['pv'] ?? 100,
            $heroData['atk'] ?? 15,
            $heroData['name'] ?? 'Héros',
            $heroData['def'] ?? 5,
            $heroData['speed'] ?? 10
        );
        
        // Apply a blessing if one was provided
        if ($blessingId) {
            $blessingClass = $blessingId;
            $blessingPath = __DIR__ . '/blessings/' . $blessingClass . '.php';
            if (file_exists($blessingPath)) {
                require_once $blessingPath;
                if (class_exists($blessingClass)) {
                    $hero->addBlessing(new $blessingClass());
                }
            }
        }
        
        return $hero;
    }

    // ============================================
    // OVERRIDE STATE GETTERS
    // ============================================

    /**
     * Override getStateForUser to return the active hero's image in 5v5
     */
    public function getStateForUser($sessionId, $metaData) {
        $state = parent::getStateForUser($sessionId, $metaData);
        
        // Get the team and the active hero index
        $isP1 = ($metaData['player1']['session'] === $sessionId);
        $heroesData = $isP1 ? ($metaData['player1']['heroes'] ?? []) : ($metaData['player2']['heroes'] ?? []);
        $currentIndex = $isP1 ? $this->currentPlayer1Index : $this->currentPlayer2Index;
        $oppCurrentIndex = $isP1 ? $this->currentPlayer2Index : $this->currentPlayer1Index;
        
        // In 5v5, show the ACTIVE HERO's name (display_name holds the team name)
        $myTeam = $isP1 ? $this->player1Team : $this->player2Team;
        $oppTeam = $isP1 ? $this->player2Team : $this->player1Team;
        
        $myActiveHero = $myTeam[$currentIndex] ?? null;
        $oppActiveHero = $oppTeam[$oppCurrentIndex] ?? null;
        
        if ($myActiveHero) {
            $state['me']['name'] = $myActiveHero->getName();
            $state['me']['type'] = $myActiveHero->getType();
        }
        
        if ($oppActiveHero) {
            $state['opponent']['name'] = $oppActiveHero->getName();
            $state['opponent']['type'] = $oppActiveHero->getType();
        }
        
        // Active hero image - always 'p1' for the player (left side of the screen)
        if (isset($heroesData[$currentIndex]['images'])) {
            $state['me']['img'] = $heroesData[$currentIndex]['images']['p1'] ?? $state['me']['img'];
        }
        
        // Same for the opponent - always 'p2' (right side of the screen)
        $oppHeroesData = $isP1 ? ($metaData['player2']['heroes'] ?? []) : ($metaData['player1']['heroes'] ?? []);
        
        if (isset($oppHeroesData[$oppCurrentIndex]['images'])) {
            $state['opponent']['img'] = $oppHeroesData[$oppCurrentIndex]['images']['p2'] ?? $state['opponent']['img'];
        }
        
        // Flag a forced switch if the active hero is dead
        $state['needsForcedSwitch'] = $isP1 ? $this->player1NeedsForcedSwitch : $this->player2NeedsForcedSwitch;
        
        // Add the SWITCH action if replacement heroes are available
        $teamNum = $isP1 ? 1 : 2;
        $availableSwitches = $this->getAvailableSwitchTargets($teamNum);
        
        if (!empty($availableSwitches) && !$state['needsForcedSwitch']) {
            // Only when not in a forced switch (which has its own UI)
            $state['actions']['switch'] = [
                'label' => 'Switch',
                'emoji' => '🔄',
                'canUse' => true,
                'ppText' => '',
                'description' => 'Changer de héros actif (' . count($availableSwitches) . ' disponible' . (count($availableSwitches) > 1 ? 's' : '') . ')'
            ];
        }
        
        // ===== TEAM DATA FOR THE SIDEBARS =====
        $myTeam = $isP1 ? $this->player1Team : $this->player2Team;
        $oppTeam = $isP1 ? $this->player2Team : $this->player1Team;
        
        $state['myTeam'] = $this->serializeTeamForClient($myTeam, $heroesData);
        $state['oppTeam'] = $this->serializeTeamForClient($oppTeam, $oppHeroesData);
        $state['myActiveIndex'] = $currentIndex;
        $state['oppActiveIndex'] = $oppCurrentIndex;
        
        return $state;
    }
    
    /**
     * Serialise a team for the client (with current HP)
     */
    private function serializeTeamForClient(array $team, array $originalHeroesData): array {
        $result = [];
        foreach ($team as $index => $hero) {
            $originalData = $originalHeroesData[$index] ?? [];
            $result[] = [
                'name' => $hero->getName(),
                'type' => $hero->getType(),
                'pv' => $hero->getPV(),
                'max_pv' => $hero->getBasePv(),
                'atk' => $hero->getAtk(),
                'def' => $hero->getDef(),
                'speed' => $hero->getSpeed(),
                'isDead' => $hero->isDead(),
                'images' => $originalData['images'] ?? null
            ];
        }
        return $result;
    }

    /**
     * Check for and flag forced switches after a death
     */
    public function checkAndMarkForcedSwitches(): void {
        // Is player 1's active hero dead?
        if ($this->player1Team[$this->currentPlayer1Index]->isDead()) {
            $this->player1NeedsForcedSwitch = true;
            $this->logs[] = "💀 " . $this->player1Team[$this->currentPlayer1Index]->getName() . " est mort! Choisissez un remplaçant.";
        }
        
        // Is player 2's active hero dead?
        if ($this->player2Team[$this->currentPlayer2Index]->isDead()) {
            $this->player2NeedsForcedSwitch = true;
            $this->logs[] = "💀 " . $this->player2Team[$this->currentPlayer2Index]->getName() . " est mort! Choisissez un remplaçant.";
        }
    }

    /**
     * Perform a forced switch (after a death)
     * Returns true if the switch succeeded
     */
    public function performForcedSwitch(int $playerNum, int $targetIndex): bool {
        if ($playerNum !== 1 && $playerNum !== 2) return false;
        if ($targetIndex < 0 || $targetIndex >= 5) return false;
        
        $team = $playerNum === 1 ? $this->player1Team : $this->player2Team;
        $newHero = $team[$targetIndex];
        
        // The target hero must be alive
        if ($newHero->isDead()) {
            return false;
        }
        
        // Perform the switch
        if ($playerNum === 1) {
            $this->switchHeroTeam1($targetIndex);
            $this->player1NeedsForcedSwitch = false;
        } else {
            $this->switchHeroTeam2($targetIndex);
            $this->player2NeedsForcedSwitch = false;
        }
        
        // Log the forced switch
        $this->logs[] = "🔄 " . $newHero->getName() . " remplace le héros tombé!";
        
        return true;
    }

    // ============================================
    // TURN RESOLUTION (override so switches go first)
    // ============================================

    /**
     * Override resolveMultiTurn so switches run FIRST,
     * before every other action, regardless of speed.
     */
    public function resolveMultiTurn($p1ActionKey, $p2ActionKey) {
        $this->turnActions = [];
        $this->captureInitialStates();
        $this->logs[] = "--- Tour " . $this->turn . " ---";

        // === onTurnStart blessing hooks ===
        foreach ($this->player->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->player, $this);
        }
        foreach ($this->enemy->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->enemy, $this);
        }

        // ===== SWITCH PHASE (PRIORITY) =====
        // Switches always run first
        $p1IsSwitch = strpos($p1ActionKey, 'switch:') === 0;
        $p2IsSwitch = strpos($p2ActionKey, 'switch:') === 0;

        if ($p1IsSwitch) {
            $parts = explode(':', $p1ActionKey);
            if (count($parts) === 2 && is_numeric($parts[1])) {
                $targetIndex = (int)$parts[1];
                $this->executeSwitchAction($targetIndex, $this->player);
            }
        }

        if ($p2IsSwitch) {
            $parts = explode(':', $p2ActionKey);
            if (count($parts) === 2 && is_numeric($parts[1])) {
                $targetIndex = (int)$parts[1];
                $this->executeSwitchAction($targetIndex, $this->enemy);
            }
        }

        // If both players switched, end the turn without combat actions
        if ($p1IsSwitch && $p2IsSwitch) {
            $this->turn++;
            return;
        }

        // Determine the non-switch actions
        $p1FinalAction = $p1IsSwitch ? 'attack' : $p1ActionKey; // Switch already done: default to attack
        $p2FinalAction = $p2IsSwitch ? 'attack' : $p2ActionKey;

        // ===== EFFECT PHASES (same as Combat) =====
        if ($this->turn > 1) {
            $first = $this->player;
            $second = $this->enemy;
            
            $this->resolveDamageEffectsFor($first);
            if ($this->checkDeath($first)) return;
            
            $this->resolveDamageEffectsFor($second);
            if ($this->checkDeath($second)) return;
            
            $this->resolveStatEffectsFor($first);
            $this->processBuffsFor($first);
            
            $this->resolveStatEffectsFor($second);
            $this->processBuffsFor($second);
        }

        // ===== COMBAT ACTION PHASE =====
        // Order by speed
        [$first, $second] = $this->getOrderedFighters();
        $playerIsFirst = ($first === $this->player);

        $firstActionKey = $playerIsFirst ? $p1FinalAction : $p2FinalAction;
        $secondActionKey = $playerIsFirst ? $p2FinalAction : $p1FinalAction;

        // Action 1
        $target1 = ($first === $this->player) ? $this->enemy : $this->player;
        $this->performAction($first, $target1, $firstActionKey);
        
        if ($this->checkDeath($target1)) return;

        // Action 2
        $target2 = ($second === $this->player) ? $this->enemy : $this->player;
        $this->performAction($second, $target2, $secondActionKey);
        
        if ($this->checkDeath($target2)) return;

        $this->turn++;
    }

    // ============================================
    // COMBAT ACTIONS
    // ============================================

    /**
     * Execute a combat action (including hero switches)
     * 
     * @param string $action 'attack', 'spell', 'defend', 'switch', etc.
     * @param mixed $params Extra parameters (e.g. index for a switch)
     */
    public function executeAction(string $action, mixed $params = null): void {
        // Switch actions are handled separately
        if ($action === 'switch') {
            $this->executeSwitchAction($params);
        } else {
            // Anything else goes through the parent
            parent::executeAction($action, $params);
        }
    }

    /**
     * Switch to another hero
     * 
     * @param int $targetIndex Target hero index (0-4)
     * @param Personnage|null $actor Switching actor, if known
     */
    private function executeSwitchAction(int $targetIndex, ?Personnage $actor = null): void {
        // Work out which player is switching (from the actor when possible)
        $isPlayer1 = null;
        if ($actor !== null) {
            if (in_array($actor, $this->player1Team, true)) {
                $isPlayer1 = true;
            } elseif (in_array($actor, $this->player2Team, true)) {
                $isPlayer1 = false;
            }
        }
        // Fallback: use turn parity when the actor is not found
        if ($isPlayer1 === null) {
            $isPlayer1 = $this->turn % 2 === 1; // Odd turns = P1, even = P2
        }

        // Get the current hero and validate the index
        $team = $isPlayer1 ? $this->player1Team : $this->player2Team;
        $currentIndex = $isPlayer1 ? $this->currentPlayer1Index : $this->currentPlayer2Index;

        // Validations
        if ($targetIndex < 0 || $targetIndex >= 5) {
            $this->logs[] = "❌ Index de héros invalide: $targetIndex";
            return;
        }

        if ($targetIndex === $currentIndex) {
            $this->logs[] = "❌ Déjà en combat avec ce héros";
            return;
        }

        $newHero = $team[$targetIndex];

        // The target hero must be alive
        if ($newHero->isDead()) {
            $this->logs[] = "❌ " . $newHero->getName() . " est mort";
            return;
        }

        // Perform the switch
        if ($isPlayer1) {
            $this->switchHeroTeam1($targetIndex);
        } else {
            $this->switchHeroTeam2($targetIndex);
        }

        // Log the switch
        $this->logs[] = "🔄 " . $newHero->getName() . " entre en combat!";
        $this->switchLogs[] = [
            'turn' => $this->turn,
            'player' => $isPlayer1 ? 1 : 2,
            'hero' => $newHero->getName(),
            'heroIndex' => $targetIndex
        ];
    }

    /**
     * Override performAction to handle switch actions (format: "switch:X")
     * @param Personnage $actor The acting character
     * @param Personnage $target The target (may be null for a switch)
     * @param string $actionKey The action key (e.g. "attack", "switch:3")
     */
    protected function performAction(Personnage $actor, Personnage $target, string $actionKey): void {
        // Is this a switch action?
        if (strpos($actionKey, 'switch:') === 0) {
            // Parse "switch:X" to extract the index
            $parts = explode(':', $actionKey);
            if (count($parts) === 2 && is_numeric($parts[1])) {
                $targetIndex = (int)$parts[1];
                $this->executeSwitchAction($targetIndex, $actor);
                return;
            } else {
                $this->logs[] = "❌ Format d'action switch invalide: " . $actionKey;
                return;
            }
        }
        
        // Every other action uses the parent logic
        parent::performAction($actor, $target, $actionKey);
    }

    /**
     * Switch team 1's hero
     */
    private function switchHeroTeam1(int $targetIndex): void {
        // Update the current player
        $this->player = $this->player1Team[$targetIndex];
        $this->currentPlayer1Index = $targetIndex;

        // Update opponent references for passives
        $this->player->setCurrentOpponent($this->enemy);
    }

    /**
     * Switch team 2's hero
     */
    private function switchHeroTeam2(int $targetIndex): void {
        // Update the current enemy
        $this->enemy = $this->player2Team[$targetIndex];
        $this->currentPlayer2Index = $targetIndex;

        // Update opponent references for passives
        $this->enemy->setCurrentOpponent($this->player);
    }

    // ============================================
    // TEAM GETTERS
    // ============================================

    /**
     * Player 1's full team
     */
    public function getPlayer1Team(): array {
        return $this->player1Team;
    }

    /**
     * Player 2's full team
     */
    public function getPlayer2Team(): array {
        return $this->player2Team;
    }

    /**
     * Current hero indexes
     */
    public function getCurrentIndices(): array {
        return [
            'player1' => $this->currentPlayer1Index,
            'player2' => $this->currentPlayer2Index
        ];
    }
    
    /**
     * Player 1's current index
     */
    public function getCurrentPlayer1Index(): int {
        return $this->currentPlayer1Index;
    }
    
    /**
     * Player 2's current index
     */
    public function getCurrentPlayer2Index(): int {
        return $this->currentPlayer2Index;
    }

    /**
     * Get a hero by team and index
     */
    public function getHeroByTeamAndIndex(int $teamNum, int $index): ?Personnage {
        if ($teamNum === 1 && isset($this->player1Team[$index])) {
            return $this->player1Team[$index];
        } elseif ($teamNum === 2 && isset($this->player2Team[$index])) {
            return $this->player2Team[$index];
        }
        return null;
    }

    // ============================================
    // STATE CAPTURE (for DB persistence)
    // ============================================

    /**
     * Capture a team's full state for persistence
     * 
     * Returns every hero's info (HP, buffs, debuffs, etc.)
     */
    public function captureTeamState(int $teamNum): array {
        $team = $teamNum === 1 ? $this->player1Team : $this->player2Team;
        
        return array_map(function($hero, $index) {
            return [
                'index' => $index,
                'name' => $hero->getName(),
                'hero_class' => get_class($hero),
                'hp' => $hero->getPV(),
                'hp_max' => $hero->getPVMax(),
                'stats' => [
                    'atk' => $hero->getAtk(),
                    'def' => $hero->getDef(),
                    'speed' => $hero->getSpeed()
                ],
                'buffs' => $this->captureBuffs($hero),
                'debuffs' => $this->captureDebuffs($hero),
                'is_dead' => $hero->isDead()
            ];
        }, $team, array_keys($team));
    }

    /**
     * Capture a hero's buffs
     */
    private function captureBuffs(Personnage $hero): array {
        // Placeholder: buffs are not captured yet
        return [];
    }

    /**
     * Capture a hero's debuffs
     */
    private function captureDebuffs(Personnage $hero): array {
        // Placeholder: debuffs are not captured yet
        return [];
    }

    /**
     * Capture the full combat state
     */
    public function getCombatState(): array {
        return [
            'turn' => $this->turn,
            'is_finished' => $this->isFinished,
            'current_indices' => $this->getCurrentIndices(),
            'player1_team_state' => $this->captureTeamState(1),
            'player2_team_state' => $this->captureTeamState(2),
            'switch_history' => $this->switchLogs
        ];
    }

    // ============================================
    // CHECKS
    // ============================================

    /**
     * Does the team have at least one hero alive?
     */
    public function isTeamAlive(int $teamNum): bool {
        $team = $teamNum === 1 ? $this->player1Team : $this->player2Team;
        
        return !empty(array_filter($team, fn($hero) => !$hero->isDead()));
    }

    /**
     * Number of living heroes in a team
     */
    public function countAliveHeroes(int $teamNum): int {
        $team = $teamNum === 1 ? $this->player1Team : $this->player2Team;
        
        return count(array_filter($team, fn($hero) => !$hero->isDead()));
    }

    /**
     * Heroes available for a switch (alive and not active)
     */
    public function getAvailableSwitchTargets(int $teamNum): array {
        $team = $teamNum === 1 ? $this->player1Team : $this->player2Team;
        $currentIndex = $teamNum === 1 ? $this->currentPlayer1Index : $this->currentPlayer2Index;
        
        $available = [];
        foreach ($team as $index => $hero) {
            if ($index !== $currentIndex && !$hero->isDead()) {
                $available[] = [
                    'index' => $index,
                    'name' => $hero->getName(),
                    'hp' => $hero->getPv(),
                    'hp_max' => $hero->getBasePv(),
                    'hp_percent' => round(($hero->getPv() / $hero->getBasePv()) * 100)
                ];
            }
        }
        
        return $available;
    }

    /**
     * Is the combat over (a whole team is dead)?
     */
    public function checkTeamElimination(): bool {
        if (!$this->isTeamAlive(1)) {
            $this->isFinished = true;
            $this->winner = $this->player2Team[0]; // Simplification
            $this->logs[] = "🎉 Équipe 1 entièrement éliminée! Victoire Équipe 2!";
            return true;
        }

        if (!$this->isTeamAlive(2)) {
            $this->isFinished = true;
            $this->winner = $this->player1Team[0]; // Simplification
            $this->logs[] = "🎉 Équipe 2 entièrement éliminée! Victoire Équipe 1!";
            return true;
        }

        return false;
    }

    // ============================================
    // OVERRIDE COMBAT METHODS FOR 5v5
    // ============================================

    /**
     * Override checkDeath to handle forced switches in 5v5.
     * Only ends the combat once the whole team is dead.
     */
    protected function checkDeath(Personnage $character): bool {
        if (!$character->isDead()) {
            return false;
        }

        // Which team lost this hero?
        $isTeam1 = in_array($character, $this->player1Team, true);
        $teamNum = $isTeam1 ? 1 : 2;
        $team = $isTeam1 ? $this->player1Team : $this->player2Team;

        // Add a death action for the animation
        $isPlayer = ($character === $this->player);
        $this->turnActions[] = [
            'phase' => 'death',
            'actor' => $isPlayer ? 'player' : 'enemy',
            'emoji' => '💀',
            'label' => 'K.O.',
            'isDeath' => true,
            'statesAfter' => $this->getStatesSnapshot()
        ];

        $this->logs[] = "💀 " . $character->getName() . " est tombé au combat!";

        // Is the whole team eliminated?
        if (!$this->isTeamAlive($teamNum)) {
            $this->isFinished = true;
            $this->winner = $isTeam1 ? $this->player2Team[0] : $this->player1Team[0];
            $this->logs[] = "🎉 Équipe $teamNum entièrement éliminée! Victoire de l'équipe adverse!";
            return true;
        }

        // Otherwise flag the forced switch
        if ($isTeam1) {
            $this->player1NeedsForcedSwitch = true;
            $this->logs[] = "🔄 Équipe 1 doit choisir un remplaçant!";
        } else {
            $this->player2NeedsForcedSwitch = true;
            $this->logs[] = "🔄 Équipe 2 doit choisir un remplaçant!";
        }

        // Return true to stop the current turn (the player must switch)
        return true;
    }

    /**
     * Override isOver: checks whether a whole team is eliminated
     */
    public function isOver(): bool {
        if ($this->isFinished) {
            return true;
        }
        
        // The combat only ends once an ENTIRE team is dead
        return !$this->isTeamAlive(1) || !$this->isTeamAlive(2);
    }

    /**
     * Override getWinner to return the right winner in 5v5
     */
    public function getWinner(): ?Personnage {
        if ($this->winner) {
            return $this->winner;
        }
        
        if (!$this->isTeamAlive(1)) {
            return $this->player2Team[$this->currentPlayer2Index];
        }
        if (!$this->isTeamAlive(2)) {
            return $this->player1Team[$this->currentPlayer1Index];
        }
        
        return null;
    }
}
