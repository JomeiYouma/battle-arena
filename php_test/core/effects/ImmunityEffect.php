<?php
/** IMMUNITYEFFECT - Immunity to negative effects */

class ImmunityEffect extends StatusEffect {
    
    public function __construct(int $duration) {
        parent::__construct('Immunité', '🛡️', $duration);
    }

    public function resolveDamage(Personnage $target): ?array {
        return null; // No damage, preventive only
    }

    public function resolveStats(Personnage $target): ?array {
        // Prevention is handled in Personnage::addStatusEffect
        return [
            'log' => "🛡️ " . $target->getName() . " est immunisé aux effets !",
            'emoji' => $this->emoji,
            'effectName' => $this->name,
            'type' => 'immunity'
        ];
    }

    public function getDescription(): string {
        return "🛡️ Immunité aux effets négatifs ({$this->duration} tour(s))";
    }
}
