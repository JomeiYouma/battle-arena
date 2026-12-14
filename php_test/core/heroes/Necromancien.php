<?php
/** NECROMANCIEN - Soul manipulation and curses */

class Necromancien extends Personnage {
    
    private ?string $lastEnemyAction = null;
    private ?array $lastEnemyActionData = null;
    
    public function __construct($pv, $atk, $name, $def = 5, $speed = 10) {
        parent::__construct($pv, $atk, $name, $def, 'Necromancien', $speed);
    }
    
    public function setLastEnemyAction(string $actionKey, array $actionData): void {
        $this->lastEnemyAction = $actionKey;
        $this->lastEnemyActionData = $actionData;
    }
    
    public function getLastEnemyAction(): ?string {
        return $this->lastEnemyAction;
    }

    public function getAvailableActions(): array {
        return [
            'attack' => [
                'label' => 'Attaque Sombre',
                'description' => 'Attaque de base (ignore 50% DEF)',
                'method' => 'attack',
                'needsTarget' => true,
                'target' => 'offensive',  // Hits the opponent
                'emoji' => '🌑'
            ],
            'ordre_necrotique' => [
                'label' => 'Ordre Nécrotique',
                'description' => 'Intercepte et retourne l\'action de l\'ennemi',
                'pp' => 3,
                'method' => 'ordreNecrotique',
                'needsTarget' => true,
                'target' => 'adaptive',  // Depends on the intercepted action
                'emoji' => '👻'
            ],
            'chaines_rituel' => [
                'label' => 'Chaînes du Rituel',
                'description' => 'Echange 25% PV restants entre combattants',
                'pp' => 1,
                'method' => 'chainesRituel',
                'needsTarget' => true,
                'target' => 'offensive',  // Hits the opponent (shared damage)
                'emoji' => '⛓️'
            ],
            'malediction' => [
                'label' => 'Malédiction',
                'description' => '5% PV max/tour (5 tours)',
                'pp' => 2,
                'method' => 'malediction',
                'needsTarget' => true,
                'target' => 'offensive',  // Hits the opponent
                'emoji' => '💀'
            ],
            'manipulation_ame' => [
                'label' => 'Manipulation de l\'Âme',
                'description' => 'Echange ATK/DEF ennemi (2 tours)',
                'pp' => 2,
                'method' => 'manipulationAme',
                'needsTarget' => true,
                'target' => 'offensive',  // Affects the opponent
                'emoji' => '🔄'
            ]
        ];
    }

    // Basic attack - ignores 50% DEF
    public function attack(Personnage $target): string {
        $baseDmg = $this->getAtk();
        $variance = $this->roll(-2, 4);
        $rawDmg = $baseDmg + $variance;
        $effectiveDef = (int) ($target->getDef() * 0.5);
        $finalDmg = max(1, $rawDmg - $effectiveDef);
        $target->receiveDamage($finalDmg, $this);
        return "lance une attaque sombre et inflige " . $finalDmg . " dégâts !";
    }

    /**
     * Determine an action's target type ('offensive', 'defensive' or 'adaptive').
     * Uses the 'target' metadata when present, otherwise falls back to keyword matching
     * @return string 'offensive' (targets the opponent), 'defensive' (targets self) or 'adaptive'
     */
    private function classifyActionTarget(string $actionKey, Personnage $target): string {
        // The enemy's available actions
        $availableActions = $target->getAvailableActions();
        
        // Use the 'target' metadata if present
        if (isset($availableActions[$actionKey]['target'])) {
            return $availableActions[$actionKey]['target'];
        }
        
        // Otherwise classify by keywords
        $beneficialKeywords = ['heal', 'soin', 'buff', 'faveur', 'transe', 'fortif', 'jour', 'nouveau', 'shield', 'bouclier', 'regen', 'restoration'];
        $offensiveKeywords = ['attack', 'attaque', 'assaut', 'coup', 'frapp', 'lance', 'concoction', 'foudre', 'conseil', 'sentence', 'noeud', 'chaîne', 'rituel', 'curse', 'poison', 'brûl', 'paralys', 'gel', 'manipulation', 'échange', 'debuff', 'malédiction'];
        
        $lowerKey = strtolower($actionKey);
        
        foreach ($beneficialKeywords as $keyword) {
            if (strpos($lowerKey, strtolower($keyword)) !== false) {
                return 'defensive';
            }
        }
        
        foreach ($offensiveKeywords as $keyword) {
            if (strpos($lowerKey, strtolower($keyword)) !== false) {
                return 'offensive';
            }
        }
        
        return 'offensive'; // Default to offensive
    }

    /**
     * Ordre Nécrotique - forces the enemy to use its ability against itself or in your favour.
     * Behaviour depends on the action type:
     * - OFFENSIVE actions: applied to the enemy (it hurts itself)
     * - DEFENSIVE actions: applied to the Necromancer (steals the benefit)
     * - ADAPTIVE actions: pick the best target
     */
    public function ordreNecrotique(Personnage $target): string {
        // All of the enemy's possible actions
        $availableActions = [];
        $baseActions = $target->getAvailableActions();
        
        foreach ($baseActions as $key => $action) {
            if ($key !== 'attack') { // Skip the basic attack, it is not interesting to steal
                $availableActions[$key] = $action;
            }
        }
        
        // No special action: fall back to attack
        if (empty($availableActions)) {
            $availableActions = ['attack' => $baseActions['attack'] ?? null];
        }
        
        $actionKeys = array_keys($availableActions);
        $selectedKey = $actionKeys[array_rand($actionKeys)];
        $action = $availableActions[$selectedKey];
        
        if (!$action || !method_exists($target, $action['method'])) {
            return "tente un Ordre Nécrotique mais l'invocation échoue...";
        }
        
        $method = $action['method'];
        $targetClassification = $this->classifyActionTarget($selectedKey, $target);
        
        try {
            $result = "";
            
            // Pick the target from the classification
            $actionTarget = $target; // Enemy by default
            
            if ($targetClassification === 'defensive') {
                // Defensive action: apply it to the Necromancer
                $actionTarget = $this;
                $message = "invoque un Ordre Nécrotique ! Détourne " . $action['label'] . " pour votre bénéfice : ";
            } 
            else if ($targetClassification === 'offensive') {
                // Offensive action: turn it against the enemy
                $actionTarget = $target;
                $message = "invoque un Ordre Nécrotique ! Force l'ennemi à utiliser " . $action['label'] . " contre lui-même : ";
            }
            else { // 'adaptive'
                // Adaptive actions: pick the best target,
                // usually the enemy when the effect is harmful
                $actionTarget = $target;
                $message = "invoque un Ordre Nécrotique ! Retourne " . $action['label'] . " : ";
            }
            
            // Run the action on the chosen target
            if ($action['needsTarget'] ?? false) {
                $result = $target->$method($actionTarget);
            } else {
                $result = $target->$method();
            }
            
            return $message . $result;
        } catch (Exception $e) {
            return "tente un Ordre Nécrotique mais l'invocation échoue mystérieusement (" . $e->getMessage() . ")...";
        }
    }

    // Chaînes du Rituel - shared damage (25% HP)
    public function chainesRituel(Personnage $target): string {
        $dmgToEnemy = (int) ($this->getPv() * 0.25);
        $dmgToSelf = (int) ($target->getPv() * 0.25);
        $target->receiveDamage($dmgToEnemy);
        $this->receiveDamage($dmgToSelf);
        return "invoque les Chaînes du Rituel ! L'ennemi subit " . $dmgToEnemy . " dégâts et moi " . $dmgToSelf . " !";
    }

    // Malédiction - DoT of 5% max HP for 5 turns
    public function malediction(Personnage $target): string {
        $dmgPerTurn = max(1, (int) ($target->getBasePv() * 0.05));
        $target->addStatusEffect(new CurseEffect(5, $dmgPerTurn), $this);
        return "lance une Malédiction terrible ! " . $dmgPerTurn . " dégâts/tour pendant 5 tours !";
    }

    // Manipulation de l'Âme - swaps ATK/DEF for 2 turns
    public function manipulationAme(Personnage $target): string {
        $target->addStatusEffect(new StatSwapEffect(2), $this);
        return "manipule l'âme de l'ennemi ! ATK et DEF échangées pendant 2 tours !";
    }
}
