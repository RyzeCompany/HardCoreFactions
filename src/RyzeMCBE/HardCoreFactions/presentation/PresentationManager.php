<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class PresentationManager implements Listener{
    private array $settings;
    private array $boards = [];
    private array $nametags = [];
    private array $territories = [];
    private array $defaults;
    private array $nextFailureLog=[];
    public function applyConfiguration(array $settings) : void{
        $settings['scoreboard']=ScoreboardConfig::prepare($settings['scoreboard']??[],$this->defaults['scoreboard']);
        $this->shutdown();$this->settings=$settings;
    }
    public function __construct(private HardCoreFactions $core){
        $core->saveResource("presentation.yml");
        $resource=$core->getResource('presentation.yml');try{$this->defaults=yaml_parse(stream_get_contents($resource));}finally{fclose($resource);}
        $config=new Config($core->getDataFolder().'presentation.yml',Config::YAML);$this->settings=$config->getAll();
        $old=$this->settings['scoreboard']??[];
        $this->settings['scoreboard']=ScoreboardConfig::prepare($old,$this->defaults['scoreboard'],true);
        if($old!==$this->settings['scoreboard']){$config->set('scoreboard',$this->settings['scoreboard']);$config->save();}
    }
    public function updatePeriod() : int{return $this->settings['scoreboard']['update-period'];}
    public function scheduledTick(int $tick) : void{
        $board=$tick%$this->updatePeriod()===0;$nametags=$tick%20===0;
        if($this->core->isReady() && ($board || $nametags)){$this->tick($board,$nametags);}
    }
    private function variables(Player $player) : array{
        $factions = $this->core->getFactionManager(); $state = $factions->state(); $uuid = FactionManager::uuid($player);
        $id = $state->getFactionId($uuid); $f = $id === null ? null : $state->info($id, time());
        $dtr = $f === null ? "" : ($f["raidable"] ? "§4" : ($f["dtr"] >= $f["maxDtr"] ? "§a" : "§e")) . number_format($f["dtr"], 2) . "§c■";
        $faction = $f === null ? "" : "§7[§e" . $f["name"] . "§7]";
        $ranks = $this->core->getRankManager();
        return ["{{prefix}}" => $ranks->getPrefix($player->getName()), "{{suffix}}" => $ranks->getSuffix($player->getName()),
            "{{rank}}" => $ranks->getRank($player->getName()), "{{player}}" => $player->getName(), "{{name}}" => $player->getName(),
            "{{faction}}" => $faction, "{{separator}}" => $f === null ? "" : "§7 | ", "{{dtr}}" => $dtr,
            "{{factionLine}}" => $f === null ? "" : $faction . "§7[" . $dtr . "§7]\n",
            "{{money}}" => (string) $state->balance($uuid), "{{kills}}" => (string) $this->core->getStatsManager()->data($uuid)["kills"]];
    }
    private function render(string $text, array $variables = []) : string{return str_replace("&", "§", strtr($text, $variables));}
    private function line(Player $player,string $key, array $variables = []) : string{
        $fallbacks = ["Rally"=>"&eRally&7: &f{world} {x}, {y}, {z}", "Claim" => "&eClaim&r&7: {claim}", "Conquest" => "&6&lConquest&r &7[{target} pts]",
            "ConquestOwn" => "&eTu faccion&7: &f{points}", "ConquestLeader" => "&6{faction}&7: &f{points}",
            "ConquestZone" => "{zone}&7: &f{faction} &7[{time}]"];
        return $this->contentLine($player,(string)($this->settings['scoreboard'][$key]??$fallbacks[$key]??$key),$variables);
    }
    private function contentLine(Player $player,string $template,array $variables=[]) : string{
        $s=$this->settings['scoreboard'];
        if(trim(preg_replace('/§[0-9a-v]/iu','',$this->render($template,$variables)))===''){return '';}
        return $this->render(ScoreRows::styled($template,$this->core->preference($player,'color'),$s['accent'],$s['line-prefix']),$variables);
    }

    /** Change template accents before substituting semantic claim/DTR values. */
    private function accent(Player $p,string $template) : string{
        $color=$this->core->preference($p,'color');
        return ScoreRows::accent($template,$color);
    }
    private function territoryText(Player $player, array $territory) : string{
        $own = $territory["type"] === "faction" && $this->core->getFactionManager()->state()->getFactionId(FactionManager::uuid($player)) === $territory["id"];
        $color = $own || $territory["type"] === "spawn" ? "§a" : "§c";
        return $color . $territory["name"];
    }

    private function territoryChanged(Player $player, Position $to, ?Position $from = null) : void{
        $uuid = FactionManager::uuid($player); $claims = $this->core->getClaimManager();
        $old = $this->territories[$uuid] ?? ($from === null ? null : $claims->territoryAt($from));
        $current = $claims->territoryAt($to); $this->territories[$uuid] = $current;
        if($old !== null && $old["world"] === $current["world"] && $old["id"] === $current["id"] && $old["name"] === $current["name"]){return;}
        $messages = $this->core->getMessages();
        if($old !== null){$player->sendMessage($messages->get("territory_leaving", ["claim" => $this->territoryText($player, $old)]));}
        $player->sendMessage($messages->get("territory_entering", ["claim" => $this->territoryText($player, $current)]));
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        if($this->core->isReady()){$this->territoryChanged($event->getPlayer(), $event->getPlayer()->getPosition());}
    }

    /** @priority MONITOR */
    public function onMoved(PlayerMoveEvent $event) : void{
        if($this->core->isReady() && !$event->isCancelled() && $this->core->getLoggerManager()->hasJoined($event->getPlayer())){
            $this->territoryChanged($event->getPlayer(), $event->getTo(), $event->getFrom());
        }
    }

    /** @priority HIGHEST */
    public function onChat(PlayerChatEvent $event) : void{
        if(!$this->core->isReady()){return;}
        $player = $event->getPlayer(); $factions = $this->core->getFactionManager();
        $event->setMessage(strtr($event->getMessage(), ["e_death" => "", "e_heart" => "", "e_L" => ""]));
        if($factions->isFactionChat($player)){
            $id = $factions->state()->getFactionId(FactionManager::uuid($player));
            $event->setRecipients(array_values(array_filter($event->getRecipients(), static fn($recipient) : bool =>
                $recipient instanceof Player && $factions->state()->getFactionId(FactionManager::uuid($recipient)) === $id)));
            $event->setFormatter(new HcfChatFormatter($this->core->getMessages()->get("faction_player_chat")));
        }else{
            $event->setRecipients(array_values(array_filter($event->getRecipients(),fn($recipient):bool=>!$recipient instanceof Player || $this->core->preference($recipient,'chat'))));
            $layout = (string) $this->settings["chat-format"];
            // Existing installations gain the tag next to the rank without rewriting their YAML.
            if(!str_contains($layout, '{{custom_prefix}}')){$layout = str_replace('{{prefix}}', '{{prefix}}{{custom_prefix}}', $layout);}
            $variables = $this->variables($player);
            $variables['{{custom_prefix}}'] = $this->core->getPrefixManager()->chatText($player);
            if($variables['{{custom_prefix}}'] !== ''){
                // Restore the rank's formatting so the cosmetic tag cannot recolor the player name.
                preg_match_all('/§[0-9a-u]/iu', str_replace('&', '§', $variables['{{prefix}}']), $rankCodes);
                $variables['{{custom_prefix}}'] .= implode('', $rankCodes[0]);
            }
            $event->setFormatter(new HcfChatFormatter($this->render($layout, $variables)));
        }
    }

    private function content(Player $player) : array{
        $territory = $this->core->getClaimManager()->territoryAt($player->getPosition());
        $sections=[];
        $add=static function(string $id,array $lines,int $minimum=1,array $compact=[]) use(&$sections):void{$sections[]=['id'=>$id,'lines'=>$lines,'minimum'=>$minimum,'compact'=>$compact];};
        $timer=fn(string $key,int $seconds):string=>$this->line($player,$key,['{time}'=>ScoreRows::timer($seconds)]);
        if($this->core->preference($player,'claim')){$add('current-territory',[$this->line($player,'Claim',['{claim}'=>$this->territoryText($player,$territory)])]);}
        $state=$this->core->getFactionManager()->state();$team=$state->getFactionId(FactionManager::uuid($player));
        $rally=$team===null?null:($state->info($team,time())['rally']??null);
        if($rally!==null){$add('rally',[$this->line($player,'Rally',['{world}'=>$rally['world'],'{x}'=>$rally['x'],'{y}'=>$rally['y'],'{z}'=>$rally['z']])]);}
        $combat = $this->core->getCombatManager(); $classes = $this->core->getClassManager();
        if(($seconds=$combat->tagRemaining($player))>0){$add('combat',[$timer('CombatTag',$seconds)]);}
        if(($seconds=$combat->pvpRemaining($player))>0){$add('pvp-protection',[$timer('Invincibility',$seconds)]);}
        $conquest = $this->core->getConquestManager()->display();
        if($conquest !== null){
            $lines=[$this->line($player,"Conquest", ["{target}" => $conquest["target"], "{arena}" => $conquest["name"]])];
            $team = $this->core->getFactionManager()->state()->getFactionId(FactionManager::uuid($player));
            if($team !== null){$lines[] = $this->line($player,"ConquestOwn", ["{points}" => $conquest["scores"][$team]["points"] ?? 0]);}
            $leader = array_key_first($conquest["scores"]);
            if($leader !== null && $leader !== $team){$lines[] = $this->line($player,"ConquestLeader", ["{faction}" => $conquest["scores"][$leader]["name"], "{points}" => $conquest["scores"][$leader]["points"]]);}
            foreach($conquest["zones"] as $zone){$lines[] = $this->line($player,"ConquestZone", ["{zone}" => $zone["zone"], "{faction}" => $zone["faction"], "{time}" => ScoreRows::timer($zone["time"])]);}
            $add('conquest',$lines,count($lines),[$lines[0]]);
        }
        $gameplay = $this->core->getGameplayManager();
        if(($seconds=$gameplay->cooldown($player,'EnderPearl'))>0){$add('enderpearl',[$timer('EnderPearl',$seconds)]);}
        $timers=[];foreach(['Apple','Gapple'] as $key){if(($seconds=$gameplay->cooldown($player,$key))>0){$timers[]=$timer($key,$seconds);}}
        foreach(['SpecialItem','AntiTrapperTarget'] as $key){if($this->core->preference($player,'cooldown:'.$key) && ($seconds=$gameplay->cooldown($player,$key))>0){
            if($key==='SpecialItem'){$add('ability-global',[$timer($key,$seconds)]);}else{$timers[]=$timer($key,$seconds);}
        }}
        foreach(['stormbreaker'=>'StormBreaker','ninjashear'=>'NinjaShear','potioncounter'=>'PotionCounter','eggports'=>'EggPort'] as $key=>$label){if($this->core->preference($player,'cooldown:'.$label) && ($seconds=$gameplay->cooldown($player,'Special:'.$key))>0){$timers[]=$timer($label,$seconds);}}
        if(($seconds=$classes->rogueRemaining($player))>0){$timers[]=$timer('RogueDelay',$seconds);}$add('player-timers',$timers);
        $teleports=[];if(($seconds=$this->core->getLoggerManager()->logoutRemaining($player))>0){$teleports[]=$timer('Logout',$seconds);}
        foreach(['home','stuck'] as $key){if(($seconds=$gameplay->teleportRemaining($player,$key))>0){$teleports[]=$timer(ucfirst($key),$seconds);}}$add('teleport-timers',$teleports);
        $globals=[];foreach(['sotw'=>'SOTW','eotw'=>'EOTW'] as $key=>$label){if(($seconds=$gameplay->eventRemaining($key))>0){$globals[]=$timer($label,$seconds);}}$add('critical-global-timers',$globals);
        if(($seconds=$gameplay->eventRemaining('keyall'))>0){$add('global-timers',[$timer('KeyAll',$seconds)]);}
        $koth = $this->core->getKothManager()->display();
        if($koth!==null){
            $lines=[$this->line($player,'KOTH',['{kothName}'=>$koth['name'],'{time}'=>ScoreRows::timer($koth['time'])]),$this->line($player,'KothStatus',['{status}'=>$koth['status']])];
            if($koth['capturer']!==null){$lines[]=$this->line($player,'KothCapturer',['{player}'=>$koth['capturer'],'{faction}'=>$koth['faction']===''?'':' §7['.$koth['faction'].']']);}
            $lines[]=$timer('KothTime',$koth['time']);$add('koth',$lines,count($lines),[$lines[0],$lines[count($lines)-1]]);
        }
        $class = $classes->classOf($player);
        if($class!==null){
            $values=['{name}'=>ucfirst($class),'{energy}'=>$classes->energy($player),'{maxEnergy}'=>$classes->maxEnergy($player)];$lines=[$this->line($player,'Class',$values)];
            if($values['{maxEnergy}']>0){$lines[]=$this->line($player,'ClassEnergy',$values);}
            $add('class',$lines,count($lines),[$this->line($player,'ClassCompact',$values)]);
        }
        if($territory['type']==='spawn'){
            $uuid=FactionManager::uuid($player);$stats=$this->core->getStatsManager()->data($uuid);
            $add('spawn-stats',[$this->line($player,'Balance',['{balance}'=>number_format($state->balance($uuid))]),$this->line($player,'Kills',['{kills}'=>$stats['kills']]),$this->line($player,'Deaths',['{deaths}'=>$stats['deaths']])],3);
        }
        $focus = $this->core->getFactionManager()->focused($player);
        if($focus !== null){
            $online = 0;
            foreach($this->core->getServer()->getOnlinePlayers() as $p){if($this->core->getFactionManager()->state()->getFactionId(FactionManager::uuid($p)) === $focus["id"]){++$online;}}
            $home = $focus["home"] ?? null;
            $variables = ["{factionName}" => $focus["name"], "{factionHome}" => $home === null ? "None" : $home["x"] . ", " . $home["y"] . ", " . $home["z"],
                "{factionDTR}" => ($focus["raidable"] ? "§4" : "§a") . number_format($focus["dtr"], 2), "{onlinePlayers}" => $online];
            $lines=[];foreach($this->settings['scoreboard']['factionFocus'] as $line){$lines[]=$this->contentLine($player,$line,$variables);}
            $add('faction-focus',$lines,count($lines),array_slice($lines,0,1));
        }
        $lines=[];foreach($this->settings['scoreboard']['base-lines'] as $line){$lines[]=$this->contentLine($player,$line,$this->variables($player));}$add('custom',$lines);
        $settings=$this->settings['scoreboard'];
        return ScoreRows::sections($sections,$settings['sections'],15-count($settings['header'])-count($settings['footer']));
    }

    public function tick(bool $updateBoard=true,bool $updateNametags=true) : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if(!$player->isConnected() || !$this->core->getLoggerManager()->hasJoined($player)){continue;}
            try{
            $uuid = FactionManager::uuid($player); $variables = $this->variables($player);
            if($updateNametags){
            $this->territoryChanged($player, $player->getPosition());
            if($this->core->getClassManager()->archerRemaining($player) > 0){$variables["{{player}}"] = "§e" . $player->getName();}
            $nametag = $this->render((string) $this->settings["nametag-format"], $variables);
            if(($this->nametags[$uuid] ?? null) !== $nametag){$player->setNameTag($nametag); $this->nametags[$uuid] = $nametag;
                foreach(array_keys($this->viewerNametags) as $key){if(str_ends_with($key,':'.$uuid)){unset($this->viewerNametags[$key]);}}
            }
            $this->viewerTags($player,$nametag,$variables);
            }
            if(!$updateBoard){continue;}
            if(!$this->core->preference($player,'scoreboard')){$this->remove($player);continue;}
            $settings = $this->settings["scoreboard"];
            $lines = ScoreRows::layout($this->content($player), $settings["header"] ?? [], $settings["footer"] ?? []);
            $this->update($player, $this->render($this->accent($player,(string) $settings["title"]), $variables), array_map(fn(string $text) => $this->render($text), $lines));
            }catch(\Throwable $e){
                $id=FactionManager::uuid($player);if(time()>=($this->nextFailureLog[$id]??0)){$this->nextFailureLog[$id]=time()+30;$this->core->getLogger()->warning('Scoreboard de '.$player->getName().': '.$e->getMessage());}
            }
        }
    }

    private bool $sendingNametags=false;
    /** Keep viewer overrides when RyzeMP sends a later global metadata update. */
    /** @priority HIGHEST */
    public function onPackets(\pocketmine\event\server\DataPacketSendEvent $event) : void{
        if($this->sendingNametags||!$this->core->isReady()||$event->isCancelled()){return;}
        $property=\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties::NAMETAG;
        $replays=[];$changed=false;
        foreach($event->getTargets() as $session){
            $viewer=$session->getPlayer();$packets=[];
            foreach($event->getPackets() as $packet){
                $copy=$packet;
                if($viewer!==null&&!$this->core->preference($viewer,'nametag')&&
                    ($packet instanceof \pocketmine\network\mcpe\protocol\SetActorDataPacket || $packet instanceof \pocketmine\network\mcpe\protocol\AddPlayerPacket)&&isset($packet->metadata[$property])){
                    $target=$viewer->getWorld()->getEntity($packet->actorRuntimeId);
                    if($target instanceof Player){
                        $variables=$this->variables($target);$variables['{{faction}}']=$variables['{{separator}}']=$variables['{{dtr}}']=$variables['{{factionLine}}']='';
                        if($this->core->getClassManager()->archerRemaining($target)>0){$variables['{{player}}']='§e'.$target->getName();}
                        $copy=clone $packet;$copy->metadata[$property]=new \pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty($this->render((string)$this->settings['nametag-format'],$variables));$changed=true;
                    }
                }
                $packets[]=$copy;
            }
            $replays[]=[$session,$packets];
        }
        if(!$changed){return;}if(count($replays)===1){$event->setPackets($replays[0][1]);return;}$event->cancel();$this->sendingNametags=true;
        try{foreach($replays as [$session,$packets]){foreach($packets as $packet){$session->sendDataPacket($packet);}}}finally{$this->sendingNametags=false;}
    }
    private array $viewerNametags=[];
    private function viewerTags(Player $target,string $full,array $variables) : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){
            if($viewer===$target){continue;}
            $key=FactionManager::uuid($viewer).':'.FactionManager::uuid($target);
            $simple=$variables;$simple['{{faction}}']=$simple['{{separator}}']=$simple['{{dtr}}']=$simple['{{factionLine}}']='';
            $text=$this->core->preference($viewer,'nametag')?$full:$this->render((string)$this->settings['nametag-format'],$simple);
            if(!isset($this->viewerNametags[$key])&&$text===$full){continue;}
            if(($this->viewerNametags[$key]??null)===$text){continue;}
            // sendData belongs to the target; the viewer receives that entity's override.
            $target->sendData([$viewer],[\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties::NAMETAG=>new \pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty($text)]);
            $this->viewerNametags[$key]=$text;
        }
    }
    private function entry(int $index, string $text) : ScorePacketEntry{
        $entry = new ScorePacketEntry(); $entry->scoreboardId = $index + 1; $entry->objectiveName = "hcf";
        $entry->score = $index + 1; $entry->type = ScorePacketEntry::TYPE_FAKE_PLAYER;
        $entry->actorUniqueId = null; $entry->customName = " " . $text . "§r§" . dechex($index);
        return $entry;
    }
    private function update(Player $player, string $title, array $lines) : void{
        $uuid = FactionManager::uuid($player); $old = $this->boards[$uuid] ?? null;
        if($lines === []){$this->remove($player); return;}
        if($old !== null && $old["title"] !== $title){$this->remove($player); $old = null;}
        $network = $player->getNetworkSession();
        if($old === null){$network->sendDataPacket(SetDisplayObjectivePacket::create("sidebar", "hcf", $title, "dummy", SetDisplayObjectivePacket::SORT_ORDER_ASCENDING));}
        $remove = []; $change = [];
        foreach($old["lines"] ?? [] as $i => $text){if(($lines[$i] ?? null) !== $text){$remove[] = $this->entry($i, $text);}}
        foreach($lines as $i => $text){if(($old["lines"][$i] ?? null) !== $text){$change[] = $this->entry($i, $text);}}
        if($remove !== []){$network->sendDataPacket(SetScorePacket::create(SetScorePacket::TYPE_REMOVE, $remove));}
        if($change !== []){$network->sendDataPacket(SetScorePacket::create(SetScorePacket::TYPE_CHANGE, $change));}
        $this->boards[$uuid] = ["title" => $title, "lines" => $lines];
    }
    private function remove(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        if(isset($this->boards[$uuid])){
            if($player->isConnected()){$player->getNetworkSession()->sendDataPacket(RemoveObjectivePacket::create("hcf"));}
            unset($this->boards[$uuid]);
        }
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && ($player = $event->getEntity()) instanceof Player){
            if($event->getFrom()->getWorld() !== $event->getTo()->getWorld()){$this->remove($player);}
            if($this->core->isReady() && $this->core->getLoggerManager()->hasJoined($player)){$this->territoryChanged($player, $event->getTo(), $event->getFrom());}
        }
    }
    public function onQuit(PlayerQuitEvent $event) : void{$this->remove($event->getPlayer()); $uuid = FactionManager::uuid($event->getPlayer()); unset($this->nametags[$uuid], $this->territories[$uuid],$this->nextFailureLog[$uuid]);foreach(array_keys($this->viewerNametags) as $key){if(str_starts_with($key,$uuid.':')||str_ends_with($key,':'.$uuid)){unset($this->viewerNametags[$key]);}}}
    public function shutdown() : void{foreach($this->core->getServer()->getOnlinePlayers() as $player){$this->remove($player);}}
}
