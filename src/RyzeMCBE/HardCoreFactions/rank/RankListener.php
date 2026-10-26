<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\rank;

use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;

final class RankListener implements Listener{

    public function __construct(private RankManager $ranks){}

    public function onJoin(PlayerJoinEvent $event) : void{
        $this->ranks->attach($event->getPlayer());
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $this->ranks->detach($event->getPlayer());
    }
}
