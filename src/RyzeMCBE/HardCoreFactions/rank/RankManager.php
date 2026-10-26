<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\rank;

use DomainException;
use pocketmine\permission\PermissionAttachment;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class RankManager{

    private array $ranks;
    private array $players;

    /** @var array<string, PermissionAttachment> */
    private array $attachments = [];

    public function prepareConfiguration(array $definitions) : array{
        $next=array_replace($this->ranks,$definitions);
        if(!isset($definitions['default'])){throw new DomainException("ranks.yml: se requiere default.");}
        foreach($next as $id=>$data){
            if(!is_string($id) || self::rankId($id)!==$id || !is_array($data) || !is_string($data['prefix'] ?? null) || !is_string($data['suffix'] ?? null) || !is_array($data['inherits'] ?? null) || !is_array($data['permissions'] ?? null)){throw new DomainException('ranks.yml: rango invalido: '.(string)$id);}
            foreach($data['inherits'] as $parent){if(!is_string($parent) || !isset($next[$parent])){throw new DomainException('ranks.yml: herencia invalida: '.$id);}}
            foreach($data['permissions'] as $node=>$allowed){if(!is_string($node) || !is_bool($allowed)){throw new DomainException('ranks.yml: permiso invalido: '.$id);}self::permissionId($node);}
            RankPermissionResolver::resolve($next,$id);
        }
        return $next;
    }
    public function applyConfiguration(array $ranks) : void{
        $this->ranks=$ranks;$this->storage->replace('ranks',$ranks);$this->refreshAll();
    }
    public function __construct(private PluginBase $plugin, private StateStore $storage){
        $plugin->saveResource("ranks.yml");
        $this->ranks = $storage->collection("ranks");
        if($this->ranks === []){
            // YAML is only the initial rank template; commands persist to SQLite.
            $this->ranks = (new Config($plugin->getDataFolder() . "ranks.yml", Config::YAML))->getAll();
        }
        $this->players = ["profiles" => $storage->collection("profiles"),
            "name-index" => $storage->collection("name-index")];
        if(!$this->hasRank("default")){
            throw new DomainException("Se requiere el rango 'default'.");
        }
        $this->save();
    }

    private function save() : void{
        $this->storage->replace("ranks", $this->ranks);
        $this->storage->replace("profiles", $this->players["profiles"]);
        $this->storage->replace("name-index", $this->players["name-index"]);
        $this->storage->flush();
    }

    private static function rankId(string $name) : string{
        $id = strtolower(trim($name));
        if(preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $id) !== 1){
            throw new DomainException("Nombre de rango invalido (letras, numeros, _ o -).");
        }
        return $id;
    }

    private static function permissionId(string $node) : string{
        $id = strtolower(trim($node));
        if(preg_match('/^[a-z][a-z0-9_.:-]*$/D', $id) !== 1){
            throw new DomainException("Nombre de permiso invalido.");
        }
        return $id;
    }

    private static function lowerName(string $name) : string{
        $name = strtolower(trim($name));
        if($name === ""){
            throw new DomainException("Indica el nombre del jugador.");
        }
        return $name;
    }

    /** @return array<string, array<string, mixed>> */
    public function listRanks() : array{
        return $this->ranks;
    }

    public function hasRank(string $name) : bool{
        return isset($this->ranks[strtolower(trim($name))]);
    }

    private function requireRank(string $name) : string{
        $id = self::rankId($name);
        if(!$this->hasRank($id)){
            throw new DomainException("El rango '" . $id . "' no existe.");
        }
        return $id;
    }

    /** @return array<string, mixed> */
    private function rankData(string $name) : array{
        $entry = $this->ranks[$name] ?? [];
        if(!is_array($entry)){
            throw new DomainException("Configuracion invalida del rango '" . $name . "'.");
        }
        return $entry;
    }

    /** @return array<string, mixed> */
    private function profile(string $name) : array{
        $id = self::lowerName($name);
        $index = $this->players["name-index"];
        $key = $index[$id] ?? "name:" . $id;
        $profiles = $this->players["profiles"];
        return is_array($profiles[$key] ?? null) ? $profiles[$key] : ["rank" => "default", "permissions" => []];
    }

    private function updateProfile(string $name, array $profile) : void{
        $id = self::lowerName($name);
        $index = $this->players["name-index"];
        $key = $index[$id] ?? "name:" . $id;
        $profiles = $this->players["profiles"];
        $profiles[$key] = $profile;
        $this->players["profiles"] = $profiles;
        $this->save();
    }

    /** Vincula el perfil conocido a UUID al conectar, incluyendo asignaciones offline previas. */
    private function bindIdentity(Player $player) : void{
        $name = self::lowerName($player->getName());
        $key = "uuid:" . strtolower($player->getUniqueId()->toString());
        $pending = "name:" . $name;
        $profiles = $this->players["profiles"];
        $index = $this->players["name-index"];
        $changed = false;

        if(!isset($profiles[$key])){
            $profiles[$key] = $profiles[$pending] ?? ["rank" => "default", "permissions" => []];
            $changed = true;
        }
        if(isset($profiles[$pending])){
            unset($profiles[$pending]);
            $changed = true;
        }
        foreach($index as $knownName => $knownKey){
            if($knownKey === $key && $knownName !== $name){
                unset($index[$knownName]);
                $changed = true;
            }
        }
        if(($index[$name] ?? null) !== $key){
            $index[$name] = $key;
            $changed = true;
        }
        if($changed){
            $this->players["profiles"] = $profiles;
            $this->players["name-index"] = $index;
            $this->save();
        }
    }

    public function getRank(string $name) : string{
        $rank = $this->profile($name)["rank"] ?? "default";
        return is_string($rank) && $this->hasRank($rank) ? $rank : "default";
    }

    public function getPrefix(string $name) : string{
        return (string) ($this->rankData($this->getRank($name))["prefix"] ?? "");
    }

    public function getSuffix(string $name) : string{
        return (string) ($this->rankData($this->getRank($name))["suffix"] ?? "");
    }

    public function setRank(string $name, string $rank) : void{
        $rank = $this->requireRank($rank);
        $profile = $this->profile($name);
        $profile["rank"] = $rank;
        $this->updateProfile($name, $profile);
        $this->refreshByName($name);
    }

    public function addRank(string $name, string $prefix = "") : void{
        $id = self::rankId($name);
        if($this->hasRank($id)){
            throw new DomainException("Ese rango ya existe.");
        }
        $this->ranks[$id] = [
            "prefix" => $prefix, "suffix" => "", "inherits" => ["default"], "permissions" => []
        ];
        $this->save();
    }

    public function deleteRank(string $name) : void{
        $id = $this->requireRank($name);
        if($id === "default"){
            throw new DomainException("No puedes borrar el rango predeterminado.");
        }
        unset($this->ranks[$id]);
        foreach($this->ranks as $otherName => $data){
            if(is_array($data)){
                $data["inherits"] = array_values(array_filter($data["inherits"] ?? [], static fn($p) => $p !== $id));
                $this->ranks[(string) $otherName] = $data;
            }
        }
        $profiles = $this->players["profiles"];
        foreach($profiles as &$profile){
            if(is_array($profile) && ($profile["rank"] ?? "default") === $id){
                $profile["rank"] = "default";
            }
        }
        unset($profile);
        $this->players["profiles"] = $profiles;
        $this->save();
        $this->refreshAll();
    }

    public function setGroupPermission(string $rank, string $node, bool $granted) : void{
        $rank = $this->requireRank($rank);
        $node = self::permissionId($node);
        $data = $this->rankData($rank);
        $permissions = $data["permissions"] ?? [];
        if(!is_array($permissions)){
            $permissions = [];
        }
        $permissions[$node] = $granted;
        $data["permissions"] = $permissions;
        $this->ranks[$rank] = $data;
        $this->save();
        $this->refreshAll();
    }

    public function unsetGroupPermission(string $rank, string $node) : void{
        $rank = $this->requireRank($rank);
        $node = self::permissionId($node);
        $data = $this->rankData($rank);
        $permissions = $data["permissions"] ?? [];
        if(is_array($permissions)){
            unset($permissions[$node]);
        }
        $data["permissions"] = $permissions;
        $this->ranks[$rank] = $data;
        $this->save();
        $this->refreshAll();
    }

    public function setPlayerPermission(string $name, string $node, bool $granted) : void{
        $node = self::permissionId($node);
        $profile = $this->profile($name);
        $permissions = $profile["permissions"] ?? [];
        if(!is_array($permissions)){
            $permissions = [];
        }
        $permissions[$node] = $granted;
        $profile["permissions"] = $permissions;
        $this->updateProfile($name, $profile);
        $this->refreshByName($name);
    }

    public function unsetPlayerPermission(string $name, string $node) : void{
        $node = self::permissionId($node);
        $profile = $this->profile($name);
        $permissions = $profile["permissions"] ?? [];
        if(is_array($permissions)){
            unset($permissions[$node]);
        }
        $profile["permissions"] = $permissions;
        $this->updateProfile($name, $profile);
        $this->refreshByName($name);
    }

    /** @return array<string, bool> */
    private function effectivePermissions(string $name) : array{
        $profile = $this->profile($name);
        $individual = $profile["permissions"] ?? [];
        return RankPermissionResolver::resolve(
            $this->ranks,
            $this->getRank($name),
            is_array($individual) ? $individual : []
        );
    }

    public function attach(Player $player) : void{
        if(!$this->storage->isReady()){
            return;
        }
        $this->bindIdentity($player);
        $key = strtolower($player->getUniqueId()->toString());
        $attachment = $this->attachments[$key] ??= $player->addAttachment($this->plugin);
        $old = array_keys($attachment->getPermissions());
        if($old !== []){
            $attachment->unsetPermissions($old);
        }
        $permissions = $this->effectivePermissions($player->getName());
        if($permissions !== []){
            $attachment->setPermissions($permissions);
        }
    }

    public function detach(Player $player) : void{
        $key = strtolower($player->getUniqueId()->toString());
        if(isset($this->attachments[$key])){
            $player->removeAttachment($this->attachments[$key]);
            unset($this->attachments[$key]);
        }
    }

    private function refreshByName(string $name) : void{
        $player = $this->plugin->getServer()->getPlayerExact($name);
        if($player !== null){
            $this->attach($player);
        }
    }

    public function refreshAll() : void{
        foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
            $this->attach($player);
        }
    }
}

