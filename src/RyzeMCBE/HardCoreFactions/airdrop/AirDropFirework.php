<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;
use pocketmine\entity\animation\FireworkParticlesAnimation;
use pocketmine\entity\object\FireworkRocket;
/** Cosmetic, as in the original plugin: native colour/sound packets without firework damage. */
final class AirDropFirework extends FireworkRocket{
    public function explode() : void{
        $this->broadcastAnimation(new FireworkParticlesAnimation($this));
        foreach($this->getExplosions() as $explosion){$this->broadcastSound($explosion->getType()->getExplosionSound());}
    }
}
