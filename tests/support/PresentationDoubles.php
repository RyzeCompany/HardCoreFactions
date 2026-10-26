<?php

declare(strict_types=1);

namespace pocketmine\player\chat{
    interface ChatFormatter{public function format(string $username, string $message) : \pocketmine\lang\Translatable|string;}
}
namespace pocketmine\network\mcpe\protocol\types{
    class ScorePacketEntry{
        public const TYPE_FAKE_PLAYER = 3;
        public int $scoreboardId; public string $objectiveName; public int $score; public int $type;
        public ?int $actorUniqueId; public ?string $customName;
    }
}
namespace pocketmine\network\mcpe\protocol{
    class SetDisplayObjectivePacket{
        public const SORT_ORDER_ASCENDING = 0;
        public static function create(string $slot, string $name, string $title, string $criteria, int $sort) : self{return new self();}
    }
    class SetScorePacket{
        public const TYPE_CHANGE = 0, TYPE_REMOVE = 1;
        public function __construct(public int $type, public array $entries){}
        public static function create(int $type, array $entries) : self{return new self($type, $entries);}
    }
    class RemoveObjectivePacket{
        public static function create(string $name) : self{return new self();}
    }
}
