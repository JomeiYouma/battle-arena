<?php
/** ATTACKBOOSTEFFECT - Temporary ATK boost */

require_once __DIR__ . '/../StatusEffect.php';

class AttackBoostEffect extends StatusEffect {
    private $atkBoost;
    private $originalAtk;
    
    public function __construct(int $duration, int $atkBoost) {
        parent::__construct('Attack Boost', '📈', $duration, 0, 0);
        $this->atkBoost = $atkBoost;
        $this->originalAtk = 0;
    }
    
    public function resolveDamage(Personnage $target): ?array {
        return null; // No damage
    }
    
    public function resolveStats(Personnage $target): ?array {
        return null; // Stats change on apply/remove, not per turn
    }
    
    public function onApply(Personnage $character): void {
        $this->originalAtk = $character->getAtk();
        $character->setAtk($this->originalAtk + $this->atkBoost);
    }
    
    public function onTurnEnd(Personnage $character): void {
        // Nothing to do each turn
    }
    
    public function onRemove(Personnage $character): void {
        $character->setAtk($this->originalAtk);
    }
    
    public function getDescription(): string {
        return "+{$this->atkBoost} ATK pour {$this->duration} tour(s)";
    }
}
?>
