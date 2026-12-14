<?php
/** DEFENSEBOOSTEFFECT - Temporary DEF boost */

require_once __DIR__ . '/../StatusEffect.php';

class DefenseBoostEffect extends StatusEffect {
    private $defBoost;
    private $originalDef;
    
    public function __construct(int $duration, int $defBoost) {
        parent::__construct('Defense Boost', '🛡️', $duration, 0, 0);
        $this->defBoost = $defBoost;
        $this->originalDef = 0;
    }
    
    public function resolveDamage(Personnage $target): ?array {
        return null; // No damage
    }
    
    public function resolveStats(Personnage $target): ?array {
        return null; // Stats change on apply/remove, not per turn
    }
    
    public function onApply(Personnage $character): void {
        $this->originalDef = $character->getDef();
        $character->setDef($this->originalDef + $this->defBoost);
    }
    
    public function onTurnEnd(Personnage $character): void {
        // Nothing to do each turn
    }
    
    public function onRemove(Personnage $character): void {
        $character->setDef($this->originalDef);
    }
    
    public function getDescription(): string {
        return "+{$this->defBoost} DEF pour {$this->duration} tour(s)";
    }
}
?>
