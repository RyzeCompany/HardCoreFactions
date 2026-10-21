<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\leaderboard;

use pocketmine\entity\Skin;

/** Preserve all five native Skin fields without image conversion. */
final class TopSkin{
    public static function encode(Skin $skin) : array{
        return ['id' => $skin->getSkinId(), 'data' => base64_encode($skin->getSkinData()),
            'cape' => base64_encode($skin->getCapeData()), 'geometry' => $skin->getGeometryName(),
            'geometryData' => base64_encode($skin->getGeometryData())];
    }

    public static function decode(array $record) : ?Skin{
        foreach(['id', 'data', 'cape', 'geometry', 'geometryData'] as $key){
            if(!isset($record[$key]) || !is_string($record[$key])){return null;}
        }
        $data = base64_decode($record['data'], true);
        $cape = base64_decode($record['cape'], true);
        $geometry = base64_decode($record['geometryData'], true);
        if($data === false || $cape === false || $geometry === false){return null;}
        try{return new Skin($record['id'], $data, $cape, $record['geometry'], $geometry);}
        catch(\InvalidArgumentException $e){return null;}
    }
}
