<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\faction;

/** Stable ranking with a bounded cache keyed by the actual displayed values. */
final class FactionListOrder{
    private ?string $fingerprint=null;
    private array $sorted=[];
    public function sort(array $rows,string $order) : array{
        $hash=hash('sha256',serialize([$rows,$order]));
        if($hash===$this->fingerprint){return $this->sorted;}
        $field=str_starts_with($order,'dtr-')?'dtr':'online';$direction=str_ends_with($order,'asc')?1:-1;
        uasort($rows,static fn(array $a,array $b):int => (($a[$field]<=>$b[$field])*$direction)
            ?: strcasecmp($a['name'],$b['name']) ?: strcmp($a['id'],$b['id']));
        $this->fingerprint=$hash;return $this->sorted=$rows;
    }
}
