<?php
/** PERSONNAGE - Abstract base class for heroes */

require_once __DIR__ . '/StatusEffect.php';
require_once __DIR__ . '/Blessing.php';
require_once __DIR__ . '/effects/DestinyLinkEffect.php';

abstract class Personnage {
    const MAX_PV = 250;
    const MAX_DEF = 50;  // Defense cap

    protected static $nbPersonnages = 0;

    protected $pv;
    protected $atk;
    protected $def;
    protected $speed;  // Speed - determines action order
    protected $name;
    protected $basePv;
    protected $baseAtk;  // Base ATK, used to revert buffs
    protected $baseDef;  // Base DEF, used to revert buffs
    protected $type;
    protected $isEvading = false;

    // --- PP SYSTEM (Power Points) ---
    protected $pp = [];

    // --- TEMPORARY BUFFS ---
    protected $activeBuffs = [];

    // --- STATUS EFFECTS (OOP) ---
    /** @var StatusEffect[] */
    protected array $statusEffects = [];


    // --- BLESSINGS ---
    /** @var Blessing[] */
    protected array $blessings = [];
    
    // --- CURRENT OPPONENT REFERENCE ---
    protected ?Personnage $currentOpponent = null;
    
    public function setCurrentOpponent(?Personnage $opponent): void {
        $this->currentOpponent = $opponent;
    }
    
    public function getCurrentOpponent(): ?Personnage {
        return $this->currentOpponent;
    }
    

    
    public function receiveDamage(int $amount, ?Personnage $attacker = null): void {
        // Hook: Blessings modifying incoming damage
        foreach ($this->blessings as $blessing) {
            $amount = $blessing->onReceiveDamage($this, $attacker ?? $this, $amount); 
            // If attacker null, we pass self as fallback or need to handle null in Blessing
        }
        $this->pv -= $amount;
        if ($this->pv < 0) $this->pv = 0;
        
        // Check for Destiny Link effect - share damage with linked target
        foreach ($this->statusEffects as $effect) {
            if ($effect instanceof DestinyLinkEffect) {
                $linkedTarget = $effect->getLinkedTarget();
                if ($linkedTarget !== null && !$linkedTarget->isDead()) {
                    $sharedDamage = (int)($amount * $effect->getDamagePercent());
                    if ($sharedDamage > 0) {
                        $linkedTarget->receiveDamage($sharedDamage);
                    }
                }
            }
        }
    }

    public function triggerHealHooks(int $amount, ?Personnage $opponent = null): void {
        // Trigger own blessings
        foreach ($this->blessings as $blessing) {
            $blessing->onHeal($this, $amount);
        }
        
        // Use the opponent passed in, or fall back to currentOpponent
        $opp = $opponent ?? $this->currentOpponent;
        
        // Trigger the opponent's blessings ("on the field" passives)
        if ($opp !== null) {
            foreach ($opp->getBlessings() as $blessing) {
                $blessing->onHeal($this, $amount);
            }
        }
    }

    public function getCurrentPP(string $actionKey): int {
        return $this->pp[$actionKey]['current'] ?? 0;
    }

    // Successful action counter (used to scale Décharge)
    protected int $successfulActionsCount = 0;

    // --- CONSTRUCTOR ---
    public function __construct($pv, $atk, $name, $def = 5, $type = "Personnage", $speed = 10) {
        self::$nbPersonnages++;
        $this->name = $name;
        $this->atk = $atk;
        $this->baseAtk = $atk;
        $this->def = min($def, self::MAX_DEF);
        $this->baseDef = min($def, self::MAX_DEF);
        $this->speed = $speed;
        $this->basePv = $pv;
        $this->type = $type;
        $this->setPv($pv);
        $this->initializePP();
    }

    /**
     * Initialise PP for each action (called after construction)
     */
    protected function initializePP(): void {
        $actions = $this->getAvailableActions();
        foreach ($actions as $key => $action) {
            if (isset($action['pp'])) {
                $this->pp[$key] = [
                    'current' => $action['pp'],
                    'max' => $action['pp']
                ];
            }
        }
    }


    // --- STATIC METHOD ---
    public static function getNbPersonnages() {
        return self::$nbPersonnages;
    }

    // --- GETTERS ---
    public function getPv() {
        return $this->pv;
    }

    public function getBaseAtk() {
        return $this->baseAtk;
    }

    public function getBaseDef() {
        return $this->baseDef;
    }

    public function getBaseSpeed() {
        return $this->speed; // speed has no separate modifiable value
    }

    public function getAtk() {
        $atk = $this->atk;
        
        foreach ($this->statusEffects as $effect) {
            $mods = $effect->getStatModifiers();
            if (isset($mods['atk'])) {
                $atk += $mods['atk'];
            }
        }
        
        foreach ($this->blessings as $blessing) {
            $atk = $blessing->modifyStat('atk', $atk, $this);
        }

        return $atk;
    }

    public function getDef() {
        $def = $this->def;
        
        foreach ($this->statusEffects as $effect) {
            $mods = $effect->getStatModifiers();
            if (isset($mods['def'])) {
                $def += $mods['def'];
            }
        }

        foreach ($this->blessings as $blessing) {
            $def = $blessing->modifyStat('def', $def, $this);
        }

        return $def;
    }

    public function getName() {
        return $this->name;
    }

    public function getBasePv() {
        return $this->basePv;
    }

    public function getType() {
        return $this->type;
    }

    public function isEvading(): bool {
        return $this->isEvading;
    }

    public function getSpeed(): int {
        $speed = $this->speed;
        
        foreach ($this->statusEffects as $effect) {
            $mods = $effect->getStatModifiers();
            if (isset($mods['speed'])) {
                $speed += $mods['speed'];
            }
        }

        foreach ($this->blessings as $blessing) {
            $speed = $blessing->modifyStat('speed', $speed, $this);
        }
        
        return max(0, $speed);
    }
    
    public function getSuccessfulActionsCount(): int {
        return $this->successfulActionsCount;
    }

    public function incrementSuccessfulActions(): void {
        $this->successfulActionsCount++;
    }

    public function resetSuccessfulActions(): void {
        $this->successfulActionsCount = 0;
    }

    /**
     * Check whether actions are blocked by a status effect (e.g. paralysis)
     * @return string|null Name of the blocking effect, or null if free to act
     */
    public function checkActionBlock(): ?string {
        foreach ($this->statusEffects as $effect) {
            if ($effect->blocksAction($this)) {
                return $effect->getName();
            }
        }
        return null;
    }

    // --- SETTERS ---
    public function setAtk($atk) {
        if ($atk > 0) {
            $this->atk = $atk;
        }
    }

    public function setDef($def) {
        if ($def >= 0) {
            $this->def = min($def, self::MAX_DEF);
        }
    }

    public function setName($name) {
        $this->name = $name;
    }

    public function setBasePv($x) {
        if ($x > self::MAX_PV) {
            $x = self::MAX_PV;
        }
        if ($x > 0) {
            $this->basePv = $x;
        }
    }

    public function setPv($x) {
        if ($x > self::MAX_PV) {
            $x = self::MAX_PV;
        }
        if ($x < 0) {
            $x = 0;
        }
        if ($x > $this->basePv) {
            $x = $this->basePv;
        }
        $this->pv = $x;
    }

    public function setEvading(bool $value): void {
        $this->isEvading = $value;
    }

    public function setSpeed(int $value): void {
        $this->speed = $value;
    }

    // --- BASE METHODS ---
    public function cri() {
        return "YOU SHALL NOT PASS !";
    }

    public function isDead() {
        return $this->pv <= 0;
    }

    /**
     * Basic attack - deals damage reduced by the target's defense
     * Damage is randomised within a range
     */
    public function attack(Personnage $target): string {
        // Random damage (+/- 2 around the base value)
        $baseDamage = max(1, $this->atk - $target->getDef());
        $damage = $baseDamage + $this->roll(-2, 2);
        $damage = max(1, $damage);
        
        $target->setPv($target->getPv() - $damage);

        if ($target->isDead()) {
            return "inflige " . $damage . " dégâts ! " . $target->getName() . " est K.O. !";
        } else {
            return "inflige " . $damage . " dégâts à " . $target->getName() . " (" . $target->getPv() . " PV restants)";
        }
    }

    /**
     * ABSTRACT METHOD: every subclass MUST define its actions
     * 
     * Expected format:
     * [
     *     'action_key' => [
     *         'label' => 'Displayed name',
     *         'description' => 'Tooltip description',
     *         'method' => 'method_name',
     *         'needsTarget' => true/false
     *     ]
     * ]
     */
    abstract public function getAvailableActions(): array;

    /**
     * Return the full character description for tooltips
     */
    public function getTooltipDescription(): string {
        $actions = $this->getAvailableActions();
        $desc = "📊 Stats:\n";
        $desc .= "❤️ PV: " . $this->pv . "/" . $this->basePv . "\n";
        $desc .= "⚔️ ATK: " . $this->atk . "\n";
        $desc .= "🛡️ DEF: " . $this->def . "\n\n";
        $desc .= "🎯 Compétences:\n";
        
        foreach ($actions as $action) {
            $desc .= "• " . $action['label'] . ": " . ($action['description'] ?? 'Aucune description') . "\n";
        }
        
        return $desc;
    }

    // --- TEMPORARY BUFFS ---

    /**
     * Add a temporary buff (e.g. +10 ATK for 2 turns)
     */
    public function addBuff(string $name, string $stat, int $value, int $duration): void {
        $this->activeBuffs[$name] = [
            'stat' => $stat,
            'value' => $value,
            'duration' => $duration
        ];
        
        // Apply the buff immediately
        if ($stat === 'atk') {
            $this->atk += $value;
        } elseif ($stat === 'def') {
            $this->setDef($this->def + $value);
        }
    }

    /**
     * Decrement buff durations and remove expired ones
     * @return array Logs for expired buffs
     */
    public function decrementBuffDurations(): array {
        $logs = [];
        
        foreach ($this->activeBuffs as $name => $buff) {
            $this->activeBuffs[$name]['duration']--;
            
            if ($this->activeBuffs[$name]['duration'] <= 0) {
                // Revert the buff
                if ($buff['stat'] === 'atk') {
                    $this->atk -= $buff['value'];
                } elseif ($buff['stat'] === 'def') {
                    $this->def = max(0, $this->def - $buff['value']);
                }
                
                $logs[] = "⏰ Le buff " . $name . " de " . $this->name . " a expiré !";
                unset($this->activeBuffs[$name]);
            }
        }
        
        return $logs;
    }

    /**
     * Return active buffs
     */
    public function getActiveBuffs(): array {
        return $this->activeBuffs;
    }

    // --- STATUS EFFECTS ---

    /**
     * Add a status effect to the character
     * @param StatusEffect $effect The effect to add
     * @param ?Personnage $source The character applying the effect (for blessing hooks)
     */
    public function addStatusEffect(StatusEffect $effect, ?Personnage $source = null): void {
        // Check immunity
        foreach ($this->statusEffects as $e) {
            if ($e instanceof ImmunityEffect && $effect->getName() !== 'Immunité') {
                // Immune: nothing to apply
                return; 
            }
        }

        // Hook: Let blessings modify effect duration
        foreach ($this->blessings as $blessing) {
            $modifiedDuration = $blessing->modifyEffectDuration($effect, $this, $source ?? $this);
            if ($modifiedDuration !== null) {
                $effect->setDuration($modifiedDuration);
            }
        }

        // Avoid stacking duplicates of the same type
        $effectClass = get_class($effect);
        foreach ($this->statusEffects as $key => $existing) {
            if (get_class($existing) === $effectClass) {
                // Replace the old effect with the new one
                $this->statusEffects[$key] = $effect;
                $effect->onActivate($this); // Reactivate?
                return;
            }
        }
        $this->statusEffects[] = $effect;
        $effect->onActivate($this);
    }

    /**
     * DAMAGE resolution phase (turn phases 2-3)
     * Applies damage from active effects (burn, poison, etc.)
     * @return array Results used for animations
     */
    public function resolveDamagePhase(): array {
        $results = [];
        $toRemove = [];

        foreach ($this->statusEffects as $key => $effect) {
            // Tick the delay while pending
            if ($effect->isPending()) {
                $justActivated = $effect->tick();
                if ($justActivated) {
                    $results[] = [
                        'type' => 'activation',
                        'log' => $effect->onActivate($this),
                        'emoji' => $effect->getEmoji(),
                        'effectName' => $effect->getName()
                    ];
                }
                continue;
            }

            // Resolve damage
            $damageResult = $effect->resolveDamage($this);
            if ($damageResult !== null) {
                $results[] = array_merge($damageResult, ['type' => 'damage']);
            }

            // Tick the duration
            $effect->tick();

            // Mark for removal once expired
            if ($effect->isExpired()) {
                $results[] = [
                    'type' => 'expire',
                    'log' => $effect->onExpire($this),
                    'emoji' => '✨',
                    'effectName' => $effect->getName()
                ];
                $toRemove[] = $key;
            }
        }

        // Remove expired effects
        foreach ($toRemove as $key) {
            unset($this->statusEffects[$key]);
        }
        $this->statusEffects = array_values($this->statusEffects);

        return $results;
    }

    /**
     * STATS resolution phase (turn phases 4-5)
     * Applies stat changes from effects (freeze, etc.)
     * @return array Results used for animations
     */
    public function resolveStatsPhase(): array {
        $results = [];

        foreach ($this->statusEffects as $effect) {
            if ($effect->isPending()) continue;

            $statsResult = $effect->resolveStats($this);
            if ($statsResult !== null) {
                $results[] = array_merge($statsResult, ['type' => 'stats']);
            }
        }

        return $results;
    }

    /**
     * Return all status effects (for display)
     * @return StatusEffect[]
     */
    public function getStatusEffects(): array {
        return $this->statusEffects;
    }

    /**
     * Return active (non-pending) effects for the UI
     */
    public function getActiveEffects(): array {
        $active = [];
        foreach ($this->statusEffects as $effect) {
            if (!$effect->isPending()) {
                $active[$effect->getName()] = [
                    'emoji' => $effect->getEmoji(),
                    'duration' => $effect->getDuration(),
                    'description' => $effect->getDescription(),
                    'isPending' => false
                ];
            }
        }
        return $active;
    }

    /**
     * Return pending effects for the UI
     */
    public function getPendingEffects(): array {
        $pending = [];
        foreach ($this->statusEffects as $effect) {
            if ($effect->isPending()) {
                $pending[$effect->getName()] = [
                    'emoji' => $effect->getEmoji(),
                    'turnsDelay' => $effect->getTurnsDelay(),
                    'description' => $effect->getDescription(),
                    'isPending' => true
                ];
            }
        }
        return $pending;
    }

    /**
     * Return ALL effects (active + pending) for the full UI view
     * Includes remaining duration and description for tooltips
     */
    public function getAllEffectsForUI(): array {
        $effects = [];
        foreach ($this->statusEffects as $effect) {
            $isPending = $effect->isPending();
            $effects[$effect->getName()] = [
                'emoji' => $effect->getEmoji(),
                'duration' => $isPending ? $effect->getTurnsDelay() : $effect->getDuration(),
                'description' => $effect->getDescription(),
                'isPending' => $isPending
            ];
        }
        return $effects;
    }

    /**
     * Legacy method kept for compatibility - uses the new system
     * @deprecated Use addStatusEffect() with a StatusEffect object
     */
    public function addPendingEffect(string $name, int $turnsDelay, int $duration, int $damage, string $emoji): void {
        require_once __DIR__ . '/effects/BurningEffect.php';
        $effect = new BurningEffect($duration, $damage, $turnsDelay);
        $this->addStatusEffect($effect);
    }

    /**
     * Legacy method kept for compatibility
     * @deprecated Use resolveDamagePhase() + resolveStatsPhase()
     */
    public function resolveEffects(): array {
        $damageResults = $this->resolveDamagePhase();
        $statsResults = $this->resolveStatsPhase();
        
        $logs = [];
        $emojis = [];
        
        foreach (array_merge($damageResults, $statsResults) as $result) {
            $logs[] = $result['log'];
            $emojis[] = $result['emoji'];
        }
        
        return ['logs' => $logs, 'emojis' => $emojis];
    }

    /**
     * Compute random damage within a range
     */
    protected function randomDamage(int $base, int $variance = 2): int {
        return max(1, $base + $this->roll(-$variance, $variance));
    }

    /**
     * Generate a random number, letting blessings alter it (e.g. Wheel of Fortune)
     */
    public function roll(int $min, int $max): int {
        foreach ($this->blessings as $blessing) {
            $mod = $blessing->modifyRoll($min, $max);
            if ($mod !== null) {
                $min = $mod['min'];
                $max = $mod['max'];
            }
        }
        return rand((int)$min, (int)$max);
    }

    // --- BLESSING MANAGEMENT ---

    public function addBlessing(Blessing $blessing): void {
        $this->blessings[$blessing->getId()] = $blessing;
        
        // Initialise PP for the blessing's actions
        $extraActions = $blessing->getExtraActions();
        foreach ($extraActions as $key => $action) {
            if (isset($action['pp'])) {
                $this->pp[$key] = [
                    'current' => $action['pp'],
                    'max' => $action['pp']
                ];
            }
        }
    }

    public function removeBlessing(string $id): void {
        if (isset($this->blessings[$id])) {
            // Remove PP for this blessing's actions
            $blessing = $this->blessings[$id];
            $extraActions = $blessing->getExtraActions();
            foreach ($extraActions as $key => $action) {
                if (isset($this->pp[$key])) {
                    unset($this->pp[$key]);
                }
            }
            unset($this->blessings[$id]);
        }
    }

    public function hasBlessing(string $id): bool {
        return isset($this->blessings[$id]);
    }

    public function getBlessings(): array {
        return $this->blessings;
    }
    
    /** 
     * Return the available actions, including blessing actions 
     */
    public function getAllActions(): array {
        $actions = $this->getAvailableActions();
        foreach ($this->blessings as $blessing) {
            $extra = $blessing->getExtraActions();
            $actions = array_merge($actions, $extra);
        }
        return $actions;
    }

    // --- BLESSING SPECIAL ACTIONS ---
    
    /**
     * Execute a blessing action by its key
     * @param string $actionKey The action key (e.g. 'grand_conseil')
     * @param ?Personnage $target Optional target
     * @return string The result message
     */
    public function executeBlessingAction(string $actionKey, ?Personnage $target = null): string {
        foreach ($this->blessings as $blessing) {
            $actions = $blessing->getExtraActions();
            if (isset($actions[$actionKey])) {
                return $blessing->executeAction($actionKey, $this, $target);
            }
        }
        throw new Exception("Blessing action '$actionKey' not found for " . $this->getName());
    }

    // Dynamic dispatch for blessing actions (fallback for compatibility)
    public function __call($name, $arguments) {
        // Try to find and execute a blessing action
        foreach ($this->blessings as $blessing) {
            $actions = $blessing->getExtraActions();
            foreach ($actions as $key => $data) {
                if ($data['method'] === $name) {
                    $target = $arguments[0] ?? null;
                    return $blessing->executeAction($key, $this, $target);
                }
            }
        }
        throw new Exception("Undefined method $name on " . get_class($this));
    }

    // --- PP (Power Points) ---

    /**
     * Return all PP
     */
    public function getPP(): array {
        return $this->pp;
    }

    /**
     * Return PP for a given action
     */
    public function getPPForAction(string $actionKey): ?array {
        return $this->pp[$actionKey] ?? null;
    }

    /**
     * Check whether an action can be used (enough PP)
     */
    public function canUseAction(string $actionKey): bool {
        // The basic attack has no PP (unlimited)
        if (!isset($this->pp[$actionKey])) {
            return true;
        }
        return $this->pp[$actionKey]['current'] > 0;
    }

    /**
     * Spend one PP for an action
     * @return bool True if a PP was spent
     */
    public function usePP(string $actionKey): bool {
        if (!isset($this->pp[$actionKey])) {
            return true; // No PP entry means unlimited
        }
        
        if ($this->pp[$actionKey]['current'] <= 0) {
            return false;
        }
        
        $this->pp[$actionKey]['current']--;
        return true;
    }

    /**
     * Return the formatted PP text for an action
     */
    public function getPPText(string $actionKey): string {
        if (!isset($this->pp[$actionKey])) {
            return "∞"; // Unlimited
        }
        return $this->pp[$actionKey]['current'] . "/" . $this->pp[$actionKey]['max'];
    }
}

