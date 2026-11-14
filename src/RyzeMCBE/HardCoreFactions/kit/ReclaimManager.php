<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class ReclaimManager{
    private array $reclaims;
    private array $timers;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->reclaims = $storage->collection("reclaims"); $this->timers = $storage->collection("reclaim-cooldowns");
    }
    /** Install only on a new/empty catalogue, never overwrite administrator-owned SQL data. */
    public function installDefaults() : void{
        $markers=$this->storage->collection('catalogue-state');
        if(isset($markers['reclaims'])){return;}
        if($this->reclaims===[]){
            $this->core->saveResource('reclaims.yml');
            $definitions=(new Config($this->core->getDataFolder().'reclaims.yml',Config::YAML))->get('reclaims',[]);
            if(!is_array($definitions) || count($definitions)!==17){
                throw new DomainException('reclaims.yml: se requieren los 17 rangos de Legends.');
            }
            foreach(['king','mythic','legends','zeus','infernal'] as $crate){
                if(!$this->core->getCrateManager()->exists($crate)){
                    $this->core->getLogger()->warning('Omitiendo reclaims iniciales: falta la crate '.$crate.' en SQL.');
                    return;
                }
            }
            foreach($definitions as $rank=>$quantities){
                if(!is_string($rank) || !is_array($quantities)){
                    throw new DomainException('reclaims.yml: rango no valido.');
                }
                // A server with pre-existing SQL ranks must not be reconfigured implicitly.
                if(!$this->core->getRankManager()->hasRank($rank)){
                    $this->core->getLogger()->warning('Omitiendo reclaims predeterminados: faltan rangos de Legends en SQL.');
                    return;
                }
                $items=[];
                foreach(['king','mythic','legends','zeus','infernal'] as $crate){
                    $amount=$quantities[$crate]??null;
                    if(!is_int($amount) || $amount<1 || $amount>64){
                        throw new DomainException('reclaims.yml: keys invalidas para '.$rank.'/'.$crate);
                    }
                    $items[]=$this->core->getCrateManager()->key($crate,$amount,'Reclaim');
                }
                foreach(['packages','airdrops'] as $kind){
                    $amount=$quantities[$kind]??null;
                    if(!is_int($amount) || $amount<0 || $amount>64){
                        throw new DomainException('reclaims.yml: cantidad invalida para '.$rank.'/'.$kind);
                    }
                    if($amount>0){$items[]=$kind==='packages'?
                        $this->core->getPartnerPackageManager()->item($amount):$this->core->getAirDropManager()->token($amount);}
                }
                $this->reclaims[$rank]=['name'=>ucfirst($rank==='default'?'guest':$rank),
                    'time'=>86400,'permission'=>'hardcorefactions.reclaim.use','items'=>ItemCodec::encodeAll($items)];
            }
            $this->storage->replace('reclaims',$this->reclaims);
        }
        $markers['reclaims']=['version'=>1];
        $this->storage->replace('catalogue-state',$markers);
        $this->storage->flush();
    }
    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage("§cEste comando requiere un jugador."); return true;}
        try{
            $uuid = FactionManager::uuid($sender);
            if($args === []){
                if(!$this->core->isReady() || !$sender->isAlive() || $this->core->getDeliveryManager()->pending($sender)){
                    throw new DomainException('Ya hay una entrega pendiente.');
                }
                $rank=$this->core->getRankManager()->getRank($sender->getName());
                $reclaim=$this->reclaims[$rank]??null;
                if($reclaim===null){
                    // Preserve previously configured custom/legacy reclaims.
                    foreach($this->reclaims as $candidate){
                        if($sender->hasPermission($candidate['permission'])){$reclaim=$candidate;break;}
                    }
                }
                if($reclaim===null || !$sender->hasPermission($reclaim['permission'])){
                    throw new DomainException('Tu rango no tiene reclaim configurado.');
                }
                $remaining=max(0,($this->timers[$uuid]??0)-time());
                if($remaining>0){throw new DomainException('Reclaim cooldown: '.\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($remaining,true));}
                $items=array_values(ItemCodec::decodeAll($reclaim['items']));
                if(!KitManager::fits($sender,$items,[])){throw new DomainException('Necesitas espacio para recibir tu reclaim.');}
                $this->timers[$uuid]=time()+$reclaim['time'];
                $this->storage->replace('reclaim-cooldowns',$this->timers);
                $this->core->getDeliveryManager()->queue($uuid,$items);
                $this->storage->afterCommit(function() use ($sender,$reclaim):void{
                    $this->core->getServer()->broadcastMessage($this->core->getMessages()->get('player_reclaim_correctly',
                        ['playerName'=>$sender->getName(),'rank'=>$reclaim['name']]));
                });
                return true;
            }
            if(!$this->core->getServer()->isOp($sender->getName())){throw new DomainException("You have not permissions to use this command");}
            $sub = strtolower($args[0]); $id = strtolower($args[1] ?? "");
            if($sub === "create"){
                $sender->sendForm(new FormDialog(["type" => "custom_form", "title" => "§6Reclaim Create", "content" => [
                    ["type" => "input", "text" => "Reclaim Name", "placeholder" => "Here"],
                    ["type" => "input", "text" => "Reclaim Time", "placeholder" => "3600 = 1h"],
                    ["type" => "input", "text" => "Reclaim Permission", "placeholder" => "reclaim."]]],
                    function(Player $p, array $data) : void{
                        if(!$this->core->isReady() || !$this->core->getServer()->isOp($p->getName())){return;}
                        try{
                            foreach($data as $value){if(!is_string($value) || trim($value) === ""){throw new DomainException("Completa todos los campos.");}}
                            $id = strtolower(trim($data[0])); $seconds = filter_var($data[1], FILTER_VALIDATE_INT);
                            if($seconds === false || $seconds < 1 || $seconds > 31536000){throw new DomainException("Tiempo invalido (1..31536000 segundos).");}
                            if(isset($this->reclaims[$id])){throw new DomainException("Reclaim already exists!");}
                            $this->reclaims[$id] = ["name" => trim($data[0]), "time" => $seconds, "permission" => trim($data[2]),
                                "items" => ItemCodec::encodeAll(array_filter($p->getInventory()->getContents(), static fn($item) => !ClaimManager::isTool($item)))];
                            $this->storage->replace("reclaims", $this->reclaims); $this->storage->flush(); $p->sendMessage($this->core->getMessages()->get("reclaim_created", ["reclaimName" => $this->reclaims[$id]["name"]]));
                        }catch(DomainException $e){$p->sendMessage("§c" . $e->getMessage());}
                    }));
            }elseif($sub === "list"){$sender->sendMessage($this->core->getMessages()->get("reclaim_list", ["reclaims" => implode("\n", array_column($this->reclaims, "name"))]));}
            else{
                $r = $this->reclaims[$id] ?? null; if($r === null){throw new DomainException("Does not exist reclaim " . $id);}
                if($sub === "delete"){unset($this->reclaims[$id]); $this->storage->replace("reclaims", $this->reclaims); $this->storage->flush();}
                elseif($sub === "get"){$this->core->getDeliveryManager()->queue($uuid, array_values(ItemCodec::decodeAll($r["items"])));}
                elseif($sub === "info"){$sender->sendForm(new FormDialog(["type" => "form", "title" => "§6Reclaim Info", "content" => "§6Reclaim Name: §7" . $r["name"] . "\n§6Reclaim Time: §7" . $r["time"] . "\n§6Reclaim Permission: §7" . $r["permission"], "buttons" => [["text" => "§cExit"]]], static function() : void{}));}
                else{throw new DomainException("Use: /reclaim [create|delete|list|get|info]");}
            }
        }catch(DomainException $e){$sender->sendMessage("§c" . $e->getMessage());}
        return true;
    }
}
