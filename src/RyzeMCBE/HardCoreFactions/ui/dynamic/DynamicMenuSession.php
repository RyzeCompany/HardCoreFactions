<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui\dynamic;

use InvalidArgumentException;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu;

/**
 * Updates pages within one InvMenu window. Revisions invalidate late clicks.
 */
final class DynamicMenuSession{
    private ?DynamicMenuPage $page = null;
    /** @var list<DynamicMenuPage> */
    private array $history = [];
    private int $revision = 0;
    private bool $pending = false;
    private bool $closed = false;

    public function __construct(
        private readonly InvMenu $menu,
        public readonly string $type,
        public readonly ?string $scope
    ){}

    public function getMenu() : InvMenu{return $this->menu;}
    public function getPage() : ?DynamicMenuPage{return $this->page;}
    public function revision() : int{return $this->revision;}
    public function isClosed() : bool{return $this->closed;}

    public function render(DynamicMenuPage $page, bool $pushHistory = false) : void{
        if($this->closed){throw new \LogicException('Dynamic menu session is closed');}
        $size = $this->menu->getInventory()->getSize();
        foreach($page->items as $slot => $item){
            if(!is_int($slot) || $slot < 0 || $slot >= $size || !($item instanceof Item)){
                throw new InvalidArgumentException('Invalid dynamic menu slot or item');
            }
        }
        if($page->exitSlot !== null && ($page->exitSlot < 0 || $page->exitSlot >= $size)){
            throw new InvalidArgumentException('Invalid dynamic menu exit slot');
        }
        if($pushHistory && $this->page !== null){$this->history[] = $this->page;}
        $this->page = $page;
        ++$this->revision;
        $this->pending = false;
        $this->menu->getInventory()->setContents($page->items);
    }
    public function navigate(DynamicMenuPage $page) : void{$this->render($page, true);}
    public function back() : bool{
        if($this->closed || $this->history === []){return false;}
        $this->render(array_pop($this->history));
        return true;
    }
    public function refresh() : bool{
        if($this->closed || $this->page === null){return false;}
        $this->render($this->page);
        return true;
    }
    public function reserve(int $revision) : bool{
        if($this->closed || $this->pending || $this->revision !== $revision){return false;}
        $this->pending = true;
        return true;
    }
    public function isPending(int $revision) : bool{
        return !$this->closed && $this->pending && $this->revision === $revision;
    }
    public function release(int $revision) : void{
        if($this->revision === $revision){$this->pending = false;}
    }
    public function close() : void{
        $this->closed = true;
        ++$this->revision;
        $this->pending = false;
        $this->history = [];
        $this->page = null;
    }
}
