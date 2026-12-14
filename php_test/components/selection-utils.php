<?php
/** SELECTION-UTILS - Helpers to load heroes and blessings */

if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../includes/autoload.php';
}

function getHeroesList() {
    static $heroesCache = null;
    if ($heroesCache !== null) return $heroesCache;
    
    // Database only, no JSON fallback
    try {
        // HeroManager and Hero come from the autoloader
        $manager = new HeroManager();
        $heroModels = $manager->getAll();
        
        // Convert Hero models to arrays for the legacy format
        $heroesCache = array_map(function($hero) {
            return $hero->toArray();
        }, $heroModels);
        
        if (empty($heroesCache)) {
            throw new Exception("No heroes found in the database");
        }
    } catch (Exception $e) {
        error_log("CRITICAL: could not load heroes from the database: " . $e->getMessage());
        throw $e;  // Rethrow rather than fall back
    }
    
    return $heroesCache;
}

function getBlessingsList() {
    static $blessingsCache = null;
    if ($blessingsCache !== null) return $blessingsCache;
    
    $blessingsCache = [];
    $blessingsDir = CORE_PATH . '/blessings';
    
    // Map class names to images
    $imageMapping = [
        'WheelOfFortune' => 'wheel.png',
        'LoversCharm' => 'lovers.png',
        'JudgmentOfDamned' => 'judgment.png',
        'StrengthFavor' => 'strength.png',
        'MoonCall' => 'moon.png',
        'WatchTower' => 'tower.png',
        'RaChariot' => 'chariot.png',
        'HangedMan' => 'hanged.png'
    ];
    
    // Scan every PHP file in the blessings folder
    $files = glob($blessingsDir . '/*.php');
    
    foreach ($files as $file) {
        $className = basename($file, '.php');
        
        try {
            require_once $file;
            
            // Instantiate the blessing to read its details
            if (class_exists($className)) {
                $blessing = new $className();
                
                $blessingsCache[] = [
                    'id' => $className,
                    'name' => $blessing->getName(),
                    'img' => $imageMapping[$className] ?? 'default.png',
                    'desc' => $blessing->getDescription(),
                    'emoji' => $blessing->getEmoji()
                ];
            }
        } catch (Exception $e) {
            // Skip blessings that fail to load
            error_log("Could not load blessing $className: " . $e->getMessage());
        }
    }
    
    return $blessingsCache;
}

/**
 * Load a hero's actions
 * @param array $heroData Hero data (id, type, pv, atk, name, def, speed)
 * @return array Available actions
 */
function getHeroActions($heroData) {
    try {
        $heroClass = $heroData['type'];
        $tempHero = new $heroClass(
            $heroData['pv'],
            $heroData['atk'],
            $heroData['name'],
            $heroData['def'] ?? 5,
            $heroData['speed'] ?? 10
        );
        return $tempHero->getAvailableActions();
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Load a blessing's actions
 * @param string $blessingId Blessing ID
 * @return array Extra actions granted by the blessing
 */
function getBlessingActions($blessingId) {
    try {
        $blessingClass = $blessingId;
        $tempBlessing = new $blessingClass();
        return $tempBlessing->getExtraActions();
    } catch (Exception $e) {
        return [];
    }
}
?>
