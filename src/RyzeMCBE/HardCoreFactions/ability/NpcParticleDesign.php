<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

// Preserve the previous public name while both systems use the shared NPC API.
class_alias(\RyzeMCBE\HardCoreFactions\npc\NpcParticleDesign::class, __NAMESPACE__."\\NpcParticleDesign");
