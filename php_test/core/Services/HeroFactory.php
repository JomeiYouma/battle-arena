<?php
/** HEROFACTORY - Converts a Hero (database) into a Personnage (game) */

require_once __DIR__ . '/../Models/Hero.php';

class HeroFactory {
    
    public static function createFromModel(Hero $heroModel): Personnage {
        $className = $heroModel->getType();
        
        $classFile = __DIR__ . '/../heroes/' . $className . '.php';
        if (!file_exists($classFile)) {
            throw new Exception("Hero class not found: $className");
        }
        
        require_once $classFile;
        
        if (!class_exists($className)) {
            throw new Exception("Class $className does not exist");
        }
        
        return new $className(
            $heroModel->getPv(),
            $heroModel->getAtk(),
            $heroModel->getName(),
            $heroModel->getDef(),
            $heroModel->getSpeed()
        );
    }
    
    /**
     * Create from an array (JSON compatibility)
     */
    public static function createFromArray(array $data): Personnage {
        $className = $data['type'];
        
        $classFile = __DIR__ . '/../heroes/' . $className . '.php';
        if (!file_exists($classFile)) {
            throw new Exception("Hero class not found: $className");
        }
        
        require_once $classFile;
        
        return new $className(
            $data['pv'],
            $data['atk'],
            $data['name'],
            $data['def'] ?? 5,
            $data['speed'] ?? 10
        );
    }
}
