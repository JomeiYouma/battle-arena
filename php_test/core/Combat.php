<?php
/** COMBAT - Turn-based combat system */

class Combat {
    protected Personnage $player;
    protected Personnage $enemy;
    protected array $logs = [];
    protected int $turn = 1;

    // Turn actions, used for phase-by-phase animations
    protected array $turnActions = [];
    
    // State snapshot before the turn (for progressive animations)
    protected array $initialStates = [];
    
    // Combat state
    protected bool $isFinished = false;
    protected ?Personnage $winner = null;

    public function __construct(Personnage $player, Personnage $enemy) {
        $this->player = $player;
        $this->enemy = $enemy;
        
        // Cross-reference opponents so passives can react to enemy actions
        $player->setCurrentOpponent($enemy);
        $enemy->setCurrentOpponent($player);
        
        $this->logs[] = "⚔️ Combat : " . $player->getName() . " VS " . $enemy->getName();
        $this->captureInitialStates();
    }

    // --- GETTERS ---
    public function getPlayer(): Personnage { return $this->player; }
    public function getEnemy(): Personnage { return $this->enemy; }
    public function getLogs(): array { return $this->logs; }
    public function getTurn(): int { return $this->turn; }
    public function getTurnActions(): array { return $this->turnActions; }
    public function getInitialStates(): array { return $this->initialStates; }

    /**
     * Capture both fighters' states
     */
    protected function captureInitialStates(): void {
        $this->initialStates = $this->getStatesSnapshot();
    }

    /**
     * Return a snapshot of the current states
     */
    protected function getStatesSnapshot(): array {
        return [
            'player' => [
                'pv' => $this->player->getPv(),
                'basePv' => $this->player->getBasePv(),
                'atk' => $this->player->getAtk(),
                'def' => $this->player->getDef(),
                'speed' => $this->player->getSpeed()
            ],
            'enemy' => [
                'pv' => $this->enemy->getPv(),
                'basePv' => $this->enemy->getBasePv(),
                'atk' => $this->enemy->getAtk(),
                'def' => $this->enemy->getDef(),
                'speed' => $this->enemy->getSpeed()
            ]
        ];
    }

    public function getPlayerActions(): array {
        return $this->player->getAllActions();
    }

    /**
     * Determine who is faster
     */
    public function playerIsFaster(): bool {
        return $this->player->getSpeed() >= $this->enemy->getSpeed();
    }

    /**
     * Return [first, second] by speed
     */
    protected function getOrderedFighters(): array {
        if ($this->playerIsFaster()) {
            return [$this->player, $this->enemy];
        }
        return [$this->enemy, $this->player];
    }

    /**
     * Check whether a character died and handle the end of combat
     */
    protected function checkDeath(Personnage $character): bool {
        if ($character->isDead()) {
            $isPlayer = ($character === $this->player);
            $this->isFinished = true;
            $this->winner = $isPlayer ? $this->enemy : $this->player;
            
            // Add a death action for the animation
            $this->turnActions[] = [
                'phase' => 'death',
                'actor' => $isPlayer ? 'player' : 'enemy',
                'emoji' => '💀',
                'label' => 'K.O.',
                'isDeath' => true,
                'statesAfter' => $this->getStatesSnapshot()
            ];

            if ($isPlayer) {
                $this->logs[] = "💀 " . $this->player->getName() . " a été vaincu...";
            } else {
                $this->logs[] = "🏆 " . $this->player->getName() . " remporte le combat !";
            }
            
            return true;
        }
        return false;
    }

    /**
     * Effect damage phase for one character
     */
    protected function resolveDamageEffectsFor(Personnage $character): void {
        $isPlayer = ($character === $this->player);
        $results = $character->resolveDamagePhase();
        
        foreach ($results as $result) {
            $this->logs[] = $result['log'];
            $this->turnActions[] = [
                'phase' => 'damage_effect',
                'actor' => $isPlayer ? 'player' : 'enemy',
                'emoji' => $result['emoji'],
                'label' => $result['effectName'] ?? 'Effet',
                'damage' => $result['damage'] ?? 0,
                'type' => $result['type'],
                'statesAfter' => $this->getStatesSnapshot()
            ];
        }
    }

    /**
     * Effect stats phase for one character
     */
    protected function resolveStatEffectsFor(Personnage $character): void {
        $isPlayer = ($character === $this->player);
        $results = $character->resolveStatsPhase();
        
        foreach ($results as $result) {
            $this->logs[] = $result['log'];
            $this->turnActions[] = [
                'phase' => 'stat_effect',
                'actor' => $isPlayer ? 'player' : 'enemy',
                'emoji' => $result['emoji'],
                'label' => $result['effectName'] ?? 'Effet',
                'statChanges' => $result['statChanges'] ?? [],
                'type' => $result['type'],
                'statesAfter' => $this->getStatesSnapshot()
            ];
        }
    }

    /**
     * Decrement a character's buffs
     */
    protected function processBuffsFor(Personnage $character): void {
        $logs = $character->decrementBuffDurations();
        foreach ($logs as $log) {
            $this->logs[] = $log;
        }
    }

    /**
     * Execute a given action for a character
     */
    protected function performAction(Personnage $actor, Personnage $target, string $actionKey): void {
        $actorType = ($actor === $this->player) ? 'player' : 'enemy';
        $targetType = ($target === $this->player) ? 'player' : 'enemy';

        // Check for blocking statuses (e.g. Paralysis)
        $blockEffect = $actor->checkActionBlock();
        if ($blockEffect) {
            $this->logs[] = "🚫 " . $actor->getName() . " est bloqué par " . $blockEffect . " !";
            $this->turnActions[] = [
                'phase' => 'action',
                'actor' => $actorType,
                'emoji' => '🚫',
                'label' => 'Bloqué',
                'text' => 'Bloqué par ' . $blockEffect,
                'statesAfter' => $this->getStatesSnapshot()
            ];
            return;
        }

        $actions = $actor->getAllActions();
        
        // Make sure the action exists for this actor
        if (!isset($actions[$actionKey])) {
            $this->logs[] = "❌ Action invalide: " . $actionKey . " n'existe pas pour " . $actor->getName();
            return;
        }
        
        $action = $actions[$actionKey];
        $actor->usePP($actionKey);

        // Did the target dodge?
        if (($action['needsTarget'] ?? false) && $target->isEvading()) {
            $this->logs[] = "💨 " . $target->getName() . " esquive !";
            $target->setEvading(false);
            
            // Counts as cast (invocation succeeded, outcome failed)
            $actor->incrementSuccessfulActions();

            $this->turnActions[] = [
                'phase' => 'action',
                'actor' => $actorType,
                'emoji' => '💨',
                'label' => 'Esquivé !',
                'needsTarget' => true,
                'statesAfter' => $this->getStatesSnapshot()
            ];
            return;
        }

        $method = $action['method'];
        
        // Is this a blessing action?
        $isBlessingAction = $this->isActionFromBlessing($actor, $actionKey);
        
        // Execute the action
        if ($isBlessingAction) {
            $result = ($action['needsTarget'] ?? false) 
                ? $actor->executeBlessingAction($actionKey, $target) 
                : $actor->executeBlessingAction($actionKey, null);
        } else {
            $result = ($action['needsTarget'] ?? false) 
                ? $actor->$method($target) 
                : $actor->$method();
        }
        
        // Different emoji depending on who acts
        $icon = ($actor === $this->player) ? "🎮" : "🤖";
        if ($actorType === 'enemy' && isset($this->isMulti) && $this->isMulti) $icon = "🎮"; // In multiplayer, both sides are players

        // Append the action emoji if any
        $actionEmoji = $action['emoji'] ?? '';
        $this->logs[] = $icon . " " . $actor->getName() . " " . $actionEmoji . " : " . $result;
        
        // Action succeeded
        $actor->incrementSuccessfulActions();
        
        // === BLESSING HOOKS ===
        // onAttack for attacks
        if ($actionKey === 'attack' || strpos($action['method'] ?? '', 'attack') !== false) {
            foreach ($actor->getBlessings() as $blessing) {
                $blessing->onAttack($actor, $target, 0); // 0 because the exact damage is not known here
            }
        }
        
        // onTurnEnd for the actor
        foreach ($actor->getBlessings() as $blessing) {
            $blessing->onTurnEnd($actor, $this);
        }
        
        $this->turnActions[] = [
            'phase' => 'action',
            'actor' => $actorType,
            'emoji' => $action['emoji'] ?? '⚔️',
            'label' => $action['label'],
            'needsTarget' => $action['needsTarget'] ?? false,
            'statesAfter' => $this->getStatesSnapshot()
        ];
    }

    /**
     * Add animations for blessings that triggered
     */
    protected function addBlessingAnimations(Personnage $character): void {
        $isPlayer = ($character === $this->player);
        
        foreach ($character->getBlessings() as $blessing) {
            $animData = $blessing->getAnimationData();
            if ($animData !== null) {
                $this->turnActions[] = [
                    'phase' => 'blessing_passive',
                    'actor' => $isPlayer ? 'player' : 'enemy',
                    'emoji' => $animData['emoji'] ?? '',
                    'name' => $animData['name'] ?? 'Blessing',
                    'label' => $animData['message'] ?? 'Blessing activé',
                    'type' => $animData['type'] ?? 'passive',
                    'statesAfter' => $this->getStatesSnapshot()
                ];
                $this->logs[] = "✨ " . $character->getName() . " : " . ($animData['name'] ?? 'Blessing') . " - " . ($animData['message'] ?? 'Passif activé');
            }
        }
    }

    /**
     * Check whether an action comes from a blessing
     */
    protected function isActionFromBlessing(Personnage $actor, string $actionKey): bool {
        foreach ($actor->getBlessings() as $blessing) {
            $actions = $blessing->getExtraActions();
            if (isset($actions[$actionKey])) {
                return true;
            }
        }
        return false;
    }
    private function doPlayerAction(string $actionKey): void {
        $actions = $this->player->getAllActions();
        if (!isset($actions[$actionKey]) || !$this->player->canUseAction($actionKey)) {
            return;
        }
        $this->performAction($this->player, $this->enemy, $actionKey);
    }

    /**
     * Execute the enemy action (AI)
     */
    private function doEnemyAction(): void {
        if ($this->enemy->isDead()) return;

        // AI: pick an action
        $actions = $this->enemy->getAllActions();
        $available = array_filter($actions, fn($k) => $this->enemy->canUseAction($k), ARRAY_FILTER_USE_KEY);
        if (empty($available)) $available = ['attack' => $actions['attack']];

        // Prefer healing when HP is low
        $healthPct = $this->enemy->getPv() / $this->enemy->getBasePv();
        $selectedKey = 'attack'; // Default

        if ($healthPct < 0.3 && isset($available['heal'])) {
            $selectedKey = 'heal';
        } else {
            $keys = array_keys($available);
            $selectedKey = $keys[array_rand($keys)];
        }
        
        // Run through the shared method
        $this->performAction($this->enemy, $this->player, $selectedKey);
    }

    /**
     * MAIN METHOD: run a full turn through all 7 phases
     */
    public function executePlayerAction(string $actionKey): void {
        $actions = $this->player->getAllActions();
        
        if (!isset($actions[$actionKey])) {
            $this->logs[] = "❌ Action invalide !";
            return;
        }
        if (!$this->player->canUseAction($actionKey)) {
            $this->logs[] = "❌ Plus de PP !";
            return;
        }

        // Reset turn actions and capture initial states
        $this->turnActions = [];
        $this->captureInitialStates();
        $this->logs[] = "--- Tour " . $this->turn . " ---";

        // Determine turn order
        [$first, $second] = $this->getOrderedFighters();
        $playerIsFirst = ($first === $this->player);

        // === onTurnStart blessing hooks ===
        foreach ($this->player->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->player, $this);
        }
        foreach ($this->enemy->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->enemy, $this);
        }

        // ===== PHASE 2 : Effect damage - first =====
        if ($this->turn > 1) {
            $this->resolveDamageEffectsFor($first);
            $this->addBlessingAnimations($first);
            if ($this->checkDeath($first)) return;
        }

        // ===== PHASE 3 : Effect damage - second =====
        if ($this->turn > 1) {
            $this->resolveDamageEffectsFor($second);
            $this->addBlessingAnimations($second);
            if ($this->checkDeath($second)) return;
        }

        // ===== PHASE 4 : Effect stats - first =====
        if ($this->turn > 1) {
            $this->resolveStatEffectsFor($first);
            $this->addBlessingAnimations($first);
            $this->processBuffsFor($first);
        }

        // ===== PHASE 5 : Effect stats - second =====
        if ($this->turn > 1) {
            $this->resolveStatEffectsFor($second);
            $this->addBlessingAnimations($second);
            $this->processBuffsFor($second);
        }

        // ===== PHASE 6 : Action - first =====
        if ($playerIsFirst) {
            $this->doPlayerAction($actionKey);
        } else {
            $this->doEnemyAction();
        }
        
        $target = $playerIsFirst ? $this->enemy : $this->player;
        $this->addBlessingAnimations($target);
        if ($this->checkDeath($target)) return;

        // ===== PHASE 7 : Action - second =====
        if ($playerIsFirst) {
            $this->doEnemyAction();
        } else {
            $this->doPlayerAction($actionKey);
        }
        
        $target2 = $playerIsFirst ? $this->player : $this->enemy;
        $this->addBlessingAnimations($target2);
        if ($this->checkDeath($target2)) return;

        $this->turn++;
    }

    public function isOver(): bool {
        return $this->isFinished || $this->player->isDead() || $this->enemy->isDead();
    }

    public function getWinner(): ?Personnage {
        if ($this->winner) return $this->winner;
        if ($this->enemy->isDead()) return $this->player;
        if ($this->player->isDead()) return $this->enemy;
        return null;
    }
}
