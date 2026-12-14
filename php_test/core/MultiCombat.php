<?php
/** MULTICOMBAT - 1v1 multiplayer combat */

require_once __DIR__ . '/Combat.php';

// Ensure autoloader is registered for unserialize() to work
if (!function_exists('chargerClasseMultiCombat')) {
    function chargerClasseMultiCombat($classe) {
        // Look in core/
        if (file_exists(__DIR__ . '/' . $classe . '.php')) {
            require_once __DIR__ . '/' . $classe . '.php';
            return;
        }
        // Look in core/effects/
        if (file_exists(__DIR__ . '/effects/' . $classe . '.php')) {
            require_once __DIR__ . '/effects/' . $classe . '.php';
            return;
        }
        // Look in core/blessings/
        if (file_exists(__DIR__ . '/blessings/' . $classe . '.php')) {
            require_once __DIR__ . '/blessings/' . $classe . '.php';
            return;
        }
        // Look in core/heroes/
        if (file_exists(__DIR__ . '/heroes/' . $classe . '.php')) {
            require_once __DIR__ . '/heroes/' . $classe . '.php';
            return;
        }
    }
    spl_autoload_register('chargerClasseMultiCombat');
}

class MultiCombat extends Combat {
    // Multiplayer flag (used to pick log icons)
    public $isMulti = true;
    
    /**
     * Load a MultiCombat instance from a file
     */
    public static function load($filepath) {
        if (!file_exists($filepath)) return null;
        
        try {
            $content = file_get_contents($filepath);
            if ($content === false) {
                error_log("MultiCombat::load - cannot read file: $filepath");
                return null;
            }
            
            // Reject empty or invalid content
            if (empty($content)) {
                error_log("MultiCombat::load - empty file: $filepath");
                return null;
            }
            
            // Unserialize with error handling
            $obj = @unserialize($content);
            
            if ($obj === false) {
                error_log("MultiCombat::load - unserialize failed for: $filepath");
                return null;
            }
            
            // Safety net in case a plain Combat was serialised by mistake
            if ($obj instanceof Combat && !($obj instanceof MultiCombat)) {
                // Forced conversion (hacky, but works since the properties are identical)
                $serialized = serialize($obj);
                $serialized = str_replace('O:6:"Combat"', 'O:11:"MultiCombat"', $serialized);
                $obj = @unserialize($serialized);
                
                if ($obj === false) {
                    error_log("MultiCombat::load - Combat to MultiCombat conversion failed: $filepath");
                    return null;
                }
            }
            
            return $obj;
        } catch (Exception $e) {
            error_log("MultiCombat::load - Exception: " . $e->getMessage() . " for: $filepath");
            return null;
        }
    }
    
    /**
     * Factory for a new multiplayer combat
     */
    public static function create($p1Data, $p2Data) {
        $p1 = self::createHeroFromData($p1Data);
        $p2 = self::createHeroFromData($p2Data);
        
        // P1 is "player", P2 is "enemy" in the internal logic structure
        // But for turn resolution, we treat them symmetrically
        return new MultiCombat($p1, $p2);
    }

    private static function createHeroFromData($data) {
        // Support both direct hero data and nested player data with blessing_id
        $heroData = isset($data['hero']) ? $data['hero'] : $data;
        $blessingId = $data['blessing_id'] ?? null;
        
        $type = $heroData['type'];
        
        if (class_exists($type)) {
            $hero = new $type(
                $heroData['pv'],              // pv
                $heroData['atk'],             // atk
                $heroData['name'],            // name
                $heroData['def'] ?? 5,        // def (default 5)
                $heroData['speed'] ?? 10      // speed (default 10)
            );
            
            // Apply Blessing if present
            if ($blessingId) {
                // Determine class name from ID (e.g. WheelOfFortune)
                // We trust ID matches class name exactly as we set in index.php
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
        throw new Exception("Class $type not found");
    }

    public function save($filepath) {
        try {
            $dir = dirname($filepath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $result = file_put_contents($filepath, serialize($this));
            if ($result === false) {
                error_log("MultiCombat::save - cannot write file: $filepath");
                return false;
            }
            return true;
        } catch (Exception $e) {
            error_log("MultiCombat::save - Exception: " . $e->getMessage() . " for: $filepath");
            return false;
        }
    }

    /**
     * Return the winner id ('p1' or 'p2') for stats
     */
    public function getWinnerId() {
        $winner = $this->getWinner();
        if ($winner === null) {
            return null;
        }
        // player = P1, enemy = P2 internally
        return ($winner === $this->player) ? 'p1' : 'p2';
    }

    /**
     * Resolve a turn using both players' actions
     */
    public function resolveMultiTurn($p1ActionKey, $p2ActionKey) {
        // The whole turn is resolved at once.
        
        $this->turnActions = [];
        $this->captureInitialStates();
        $this->logs[] = "--- Tour " . $this->turn . " ---";
        
        // 1. Determine turn order
        [$first, $second] = $this->getOrderedFighters();
        $playerIsFirst = ($first === $this->player);
        
        // === onTurnStart blessing hooks ===
        foreach ($this->player->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->player, $this);
        }
        foreach ($this->enemy->getBlessings() as $blessing) {
            $blessing->onTurnStart($this->enemy, $this);
        }
        
        // Map actions to fighters
        // If first is the player, its action is p1ActionKey
        $firstActionKey = $playerIsFirst ? $p1ActionKey : $p2ActionKey;
        $secondActionKey = $playerIsFirst ? $p2ActionKey : $p1ActionKey;

        // ===== EFFECT PHASES (same as Combat) =====
        if ($this->turn > 1) {
            $this->resolveDamageEffectsFor($first);
            if ($this->checkDeath($first)) return;
            
            $this->resolveDamageEffectsFor($second);
            if ($this->checkDeath($second)) return;
            
            $this->resolveStatEffectsFor($first);
            $this->processBuffsFor($first);
            
            $this->resolveStatEffectsFor($second);
            $this->processBuffsFor($second);
        }

        // ===== ACTION 1 =====
        // performAction handles blocks and dodges internally
        $target1 = ($first === $this->player) ? $this->enemy : $this->player;
        $this->performAction($first, $target1, $firstActionKey);
        
        if ($this->checkDeath($target1)) return;

        // ===== ACTION 2 =====
        $target2 = ($second === $this->player) ? $this->enemy : $this->player;
        $this->performAction($second, $target2, $secondActionKey);
        
        if ($this->checkDeath($target2)) return;

        $this->turn++;
    }

    /**
     * Helper returning a hero's image path.
     * Handles both formats: 'hero' (1v1) and 'heroes' (5v5)
     */
    protected function getHeroImage($metaData, $playerKey, $imageKey) {
        $playerData = $metaData[$playerKey] ?? [];
        
        // 1v1 format: ['hero']['images']['p1']
        if (isset($playerData['hero']['images'][$imageKey])) {
            return $playerData['hero']['images'][$imageKey];
        }
        
        // 5v5 format: ['heroes'][0]['images']['p1']
        if (isset($playerData['heroes'][0]['images'][$imageKey])) {
            return $playerData['heroes'][0]['images'][$imageKey];
        }
        
        return '';
    }

    /**
     * Helper building the JSON state for the UI
     */
    public function getStateForUser($sessionId, $metaData) {
        $isP1 = ($metaData['player1']['session'] === $sessionId);
        
        $myChar = $isP1 ? $this->player : $this->enemy;
        $oppChar = $isP1 ? $this->enemy : $this->player;
        
        // Actions available to the player
        $availableActions = [];
        $actions = [];
        
        try {
            if (method_exists($myChar, 'getAllActions')) {
                $availableActions = $myChar->getAllActions();
                
                // Add PP status for each action
                foreach ($availableActions as $key => $action) {
                    $ppText = '';
                    $canUse = true;
                    
                    if (method_exists($myChar, 'getPPText')) {
                        $ppText = $myChar->getPPText($key);
                    }
                    if (method_exists($myChar, 'canUseAction')) {
                        $canUse = $myChar->canUseAction($key);
                    }
                    
                    $actions[$key] = array_merge($action, [
                        'ppText' => $ppText,
                        'canUse' => $canUse
                    ]);
                }
            }
        } catch (Exception $e) {
            error_log("Error getting available actions: " . $e->getMessage());
        }
        
        // Effects (active + pending) for the full UI view
        $myEffects = [];
        $oppEffects = [];
        
        try {
            if (method_exists($myChar, 'getAllEffectsForUI')) {
                $myEffects = $myChar->getAllEffectsForUI();
            } elseif (method_exists($myChar, 'getActiveEffects')) {
                $myEffects = $myChar->getActiveEffects();
            }
            if (method_exists($oppChar, 'getAllEffectsForUI')) {
                $oppEffects = $oppChar->getAllEffectsForUI();
            } elseif (method_exists($oppChar, 'getActiveEffects')) {
                $oppEffects = $oppChar->getActiveEffects();
            }
        } catch (Exception $e) {
            error_log("Error getting effects for UI: " . $e->getMessage());
        }
        
        return [
            'turn' => $this->turn,
            'isOver' => $this->isOver(),
            'winner' => $this->getWinner() ? ($this->getWinner() === $myChar ? 'you' : 'opponent') : null,
            'logs' => $this->logs,
            'turnActions' => $this->turnActions, // Needed for animations
            'me' => [
                'name' => $metaData[$isP1 ? 'player1' : 'player2']['display_name'] ?? $myChar->getName(),
                'type' => $myChar->getType(),
                'pv' => $myChar->getPv(),
                'max_pv' => $myChar->getBasePv(),
                'atk' => $myChar->getAtk(),
                'def' => $myChar->getDef(),
                'speed' => $myChar->getSpeed(),
                'img' => $this->getHeroImage($metaData, $isP1 ? 'player1' : 'player2', 'p1'),
                'activeEffects' => $myEffects
            ],
            'opponent' => [
                'name' => $metaData[$isP1 ? 'player2' : 'player1']['display_name'] ?? $oppChar->getName(),
                'type' => $oppChar->getType(),
                'pv' => $oppChar->getPv(),
                'max_pv' => $oppChar->getBasePv(),
                'atk' => $oppChar->getAtk(),
                'def' => $oppChar->getDef(),
                'speed' => $oppChar->getSpeed(),
                'img' => $this->getHeroImage($metaData, $isP1 ? 'player2' : 'player1', 'p2'),
                'activeEffects' => $oppEffects
            ],
            'actions' => $actions
        ];
    }
}
