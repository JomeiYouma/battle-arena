<?php
/** STATUSEFFECT - Abstract base class for status effects */

abstract class StatusEffect {
    protected string $name;
    protected string $emoji;
    protected int $duration;
    protected int $turnsDelay;
    protected int $damagePerTurn;
    
    public function __construct(string $name, string $emoji, int $duration, int $turnsDelay = 0, int $damagePerTurn = 0) {
        $this->name = $name;
        $this->emoji = $emoji;
        $this->duration = $duration;
        $this->turnsDelay = $turnsDelay;
        $this->damagePerTurn = $damagePerTurn;
    }

    public function getName(): string { return $this->name; }
    public function getEmoji(): string { return $this->emoji; }
    public function getDuration(): int { return $this->duration; }
    public function getTurnsDelay(): int { return $this->turnsDelay; }
    public function getDamagePerTurn(): int { return $this->damagePerTurn; }

    /**
     * Effect description for the UI.
     * Override in subclasses for more detail
     */
    public function getDescription(): string {
        $desc = $this->name;
        if ($this->damagePerTurn > 0) {
            $desc .= " ({$this->damagePerTurn} dégâts/tour)";
        }
        return $desc;
    }

    public function setDuration(int $duration): void {
        $this->duration = max(0, $duration);
    }

    public function isPending(): bool {
        return $this->turnsDelay > 0;
    }

    public function isExpired(): bool {
        return $this->duration <= 0 && $this->turnsDelay <= 0;
    }

    public function tick(): bool {
        if ($this->turnsDelay > 0) {
            $this->turnsDelay--;
            return $this->turnsDelay === 0;
        }
        if ($this->duration > 0) {
            $this->duration--;
        }
        return false;
    }

    // Damage phase (burn, poison) - returns ['log', 'damage', 'emoji'] or null
    abstract public function resolveDamage(Personnage $target): ?array;

    // Stats phase (buffs, debuffs) - returns ['log', 'statChanges', 'emoji'] or null
    abstract public function resolveStats(Personnage $target): ?array;

    public function onActivate(Personnage $target): string {
        return $this->emoji . " " . $this->name . " s'active sur " . $target->getName() . " !";
    }

    public function onExpire(Personnage $target): string {
        return "✨ " . $this->name . " sur " . $target->getName() . " s'est dissipé.";
    }

    public function blocksAction(Personnage $target): bool {
        return false;
    }

    public function getStatModifiers(): array {
        return [];
    }

    public function toArray(): array {
        return [
            'type' => static::class,
            'name' => $this->name,
            'emoji' => $this->emoji,
            'duration' => $this->duration,
            'turnsDelay' => $this->turnsDelay,
            'damagePerTurn' => $this->damagePerTurn
        ];
    }
}
