<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\hologram;

use Closure;
use InvalidArgumentException;
use LogicException;
use pocketmine\entity\Entity;
use pocketmine\player\Player;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\Position;

/** A managed hologram; each line has its own particle for each player session. */
final class Hologram{
    private array $lines = [];
    private array $views = [];
    private float $spacing = 0.22;
    private float $height = 0.0;
    private string $alignment = 'bottom';
    private ?Closure $renderer = null;
    private int $revision = 0;
    private bool $removed = false;

    /** @internal Create through HologramService. Closures resolve loaded positions without loading worlds. */
    public function __construct(private HologramService $service, private string $id,
        private Position|Closure|Entity $anchor, array $lines){
        if($anchor instanceof Position){$this->anchor = clone $anchor; self::validatePosition($anchor);}
        $this->setLines($lines);
    }
    public function getId() : string{return $this->id;}
    public function isRemoved() : bool{return $this->removed;}
    public function isExpired() : bool{return $this->anchor instanceof Entity && $this->anchor->isClosed();}
    private function mutable() : void{if($this->removed){throw new LogicException('Hologram already removed: ' . $this->id);}}
    private static function validatePosition(Position $position) : void{
        foreach([$position->x, $position->y, $position->z] as $value){
            if(!is_finite((float) $value)){throw new InvalidArgumentException('Hologram position must be finite.');}
        }
    }
    public function setLines(array $lines) : self{
        $this->mutable();
        if(!array_is_list($lines) || count(array_filter($lines, 'is_string')) !== count($lines)){
            throw new InvalidArgumentException('Hologram lines must be a list of strings.');
        }
        $rows = [];
        foreach($lines as $line){array_push($rows, ...explode("\n", str_replace(["\r\n", "\r"], "\n", $line)));}
        if($this->lines !== $rows){$this->lines = $rows; ++$this->revision;}
        return $this;
    }
    public function setSpacing(float $spacing) : self{
        $this->mutable();
        if(!is_finite($spacing) || $spacing <= 0){throw new InvalidArgumentException('Hologram spacing must be positive and finite.');}
        if($this->spacing !== $spacing){$this->spacing = $spacing; ++$this->revision;}
        return $this;
    }
    public function setHeight(float $height) : self{
        $this->mutable();
        if(!is_finite($height)){throw new InvalidArgumentException('Hologram height must be finite.');}
        if($this->height !== $height){$this->height = $height; ++$this->revision;}
        return $this;
    }
    /** bottom anchors the last row; top anchors the first row (legacy crates). */
    public function setAlignment(string $alignment) : self{
        $this->mutable();
        if(!in_array($alignment, ['bottom', 'top'], true)){throw new InvalidArgumentException('Use bottom or top alignment.');}
        if($this->alignment !== $alignment){$this->alignment = $alignment; ++$this->revision;}
        return $this;
    }
    /** @param ?Closure(Player, string): string $renderer */
    public function setRenderer(?Closure $renderer) : self{
        $this->mutable(); $this->renderer = $renderer; ++$this->revision; return $this;
    }
    public function moveTo(Position $position) : self{
        $this->mutable(); self::validatePosition($position);
        if($this->anchor instanceof Entity){throw new LogicException('Move the attached entity or change the hologram height.');}
        $this->anchor = clone $position; ++$this->revision; return $this;
    }
    public function getPosition() : ?Position{
        if($this->removed || $this->isExpired()){return null;}
        $position = $this->anchor instanceof Closure ? ($this->anchor)() :
            ($this->anchor instanceof Entity ? $this->anchor->getPosition() : $this->anchor);
        if($position === null){return null;}
        if(!$position instanceof Position){throw new LogicException('Hologram anchor must resolve to Position or null.');}
        if(!$position->getWorld()->isLoaded()){return null;}
        self::validatePosition($position);
        return new Position($position->x, $position->y + $this->height, $position->z, $position->getWorld());
    }
    private function canView(Player $player, Position $position) : bool{
        return $player->isConnected() && $player->getWorld() === $position->getWorld() &&
            $player->hasReceivedChunk($position->getFloorX() >> 4, $position->getFloorZ() >> 4) &&
            (!$this->anchor instanceof Entity || ($this->anchor->getViewers()[spl_object_id($player)] ?? null) === $player);
    }
    private function hideRow(Player $player, array &$row) : void{
        if(!$row['visible']){return;}
        if($player->isConnected()){
            $row['particle']->setInvisible(true);
            // The chunk may already be gone: removals must bypass World recipient filtering.
            foreach($row['particle']->encode($row['position']) as $packet){$player->getNetworkSession()->sendDataPacket($packet);}
        }
        $row['visible'] = false;
    }
    public function hide(?Player $only = null, bool $forget = false) : void{
        foreach($this->views as $id => &$view){
            if($only !== null && $view['player'] !== $only){continue;}
            foreach($view['rows'] as &$row){$this->hideRow($view['player'], $row);} unset($row);
            $view['ready'] = false;
            if($forget){unset($this->views[$id]);}
        } unset($view);
    }
    /** @return array<int, Player> Visible sessions, indexed by spl_object_id(). */
    public function getViewers() : array{
        $players = [];
        foreach($this->views as $id => $view){
            foreach($view['rows'] as $row){if($row['visible']){$players[$id] = $view['player']; break;}}
        }
        return $players;
    }
    public function refresh(?Player $only = null, bool $force = false) : void{$this->sync(true, $only, $force);}
    /** @internal Visibility/movement each tick; dynamic text only on refresh or revision. */
    public function sync(bool $refreshText = false, ?Player $only = null, bool $force = false) : void{
        if($this->removed){return;}
        if($this->isExpired()){$this->remove(); return;}
        if(!$this->service->isActive()){$this->hide(); return;}
        $position = $this->getPosition(); $online = [];
        foreach($only === null ? $this->service->getServer()->getOnlinePlayers() : [$only] as $player){
            $id = spl_object_id($player); $online[$id] = true;
            if($position === null || !$this->canView($player, $position)){$this->hide($player, !$player->isConnected()); continue;}
            $this->views[$id] ??= ['player' => $player, 'rows' => [], 'resolved' => [], 'ready' => false];
            $view = &$this->views[$id];
            foreach($this->lines as $line => $template){
                $row = $view['rows'][$line] ?? null;
                $cached = $view['resolved'][$line] ?? null;
                $text = !$refreshText && !$force && $view['ready'] && $cached !== null && $cached['revision'] === $this->revision ? $cached['text'] :
                    str_replace('&', '§', $this->renderer === null ? $template : ($this->renderer)($player, $template));
                $view['resolved'][$line] = ['text' => $text, 'revision' => $this->revision];
                if($text === ''){if(isset($view['rows'][$line])){$this->hideRow($player, $view['rows'][$line]);} continue;}
                $offset = $this->alignment === 'bottom' ? count($this->lines) - 1 - $line : -$line;
                $at = new Position($position->x, $position->y + $offset * $this->spacing, $position->z, $position->getWorld());
                $old = $row['position'] ?? null;
                if(!$force && $row !== null && $row['visible'] && $row['text'] === $text && $old->getWorld() === $at->getWorld() &&
                    $old->x === $at->x && $old->y === $at->y && $old->z === $at->z){$view['rows'][$line]['revision'] = $this->revision; continue;}
                if($row !== null && $row['visible'] && $old->getWorld() !== $at->getWorld()){$this->hideRow($player, $view['rows'][$line]);}
                $particle = $row['particle'] ?? new FloatingTextParticle($text);
                $particle->setText($text); $particle->setInvisible(false);
                $at->getWorld()->addParticle($at, $particle, [$player]);
                $view['rows'][$line] = ['particle' => $particle, 'position' => $at, 'text' => $text,
                    'visible' => true, 'revision' => $this->revision];
            }
            foreach($view['rows'] as $line => &$row){if(!array_key_exists($line, $this->lines)){$this->hideRow($player, $row);}} unset($row);
            $view['resolved'] = array_intersect_key($view['resolved'], $this->lines); $view['ready'] = true; unset($view);
        }
        if($only === null){foreach($this->views as $id => $view){if(!isset($online[$id])){$this->hide($view['player'], true);}}}
    }
    public function remove() : void{
        if($this->removed){return;}
        $this->hide(null, true); $this->removed = true; $this->renderer = null;
        // Release providers/entities even when a consumer retains the removed handle.
        $this->anchor = static fn() => null;
        $this->service->release($this);
    }
}
