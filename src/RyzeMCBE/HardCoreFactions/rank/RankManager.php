<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\rank;

use DomainException;
use pocketmine\permission\PermissionAttachment;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;

final class RankManager{

    private Config $ranks;
    private Config $players;

    /** @var array<string, PermissionAttachment> */
    private array $attachments = [];

    public function __construct(private PluginBase $plugin){
        $plugin->saveResource("ranks.yml");
        $this->ranks = new Config($plugin->getDataFolder() . "ranks.yml", Config::YAML);
        $this->players = new Config($plugin->getDataFolder() . "players.yml", Config::YAML, [
            "profiles" => [],
            "name-index" => []
        ]);
        if(!$this->hasRank("default")){
            throw new DomainException("Se requiere el rango 'default' en ranks.yml");
        }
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
        return $this->ranks->getAll();
    }

    public function hasRank(string $name) : bool{
        return $this->ranks->exists(strtolower(trim($name)));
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
        $entry = $this->ranks->get($name, []);
        if(!is_array($entry)){
            throw new DomainException("Configuracion invalida del rango '" . $name . "'.");
        }
        return $entry;
    }

    /** @return array<string, mixed> */
    private function profile(string $name) : array{
        $id = self::lowerName($name);
        $index = $this->players->get("name-index", []);
        $key = $index[$id] ?? "name:" . $id;
        $profiles = $this->players->get("profiles", []);
        return is_array($profiles[$key] ?? null) ? $profiles[$key] : ["rank" => "default", "permissions" => []];
    }

    private function updateProfile(string $name, array $profile) : void{
        $id = self::lowerName($name);
        $index = $this->players->get("name-index", []);
        $key = $index[$id] ?? "name:" . $id;
        $profiles = $this->players->get("profiles", []);
        $profiles[$key] = $profile;
        $this->players->set("profiles", $profiles);
        $this->players->save();
    }

    /** Vincula el perfil conocido a UUID al conectar, incluyendo asignaciones offline previas. */
    private function bindIdentity(Player $player) : void{
        $name = self::lowerName($player->getName());
        $key = "uuid:" . strtolower($player->getUniqueId()->toString());
        $pending = "name:" . $name;
        $profiles = $this->players->get("profiles", []);
        $index = $this->players->get("name-index", []);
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
            $this->players->set("profiles", $profiles);
            $this->players->set("name-index", $index);
            $this->players->save();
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
        $this->ranks->set($id, [
            "prefix" => $prefix, "suffix" => "", "inherits" => ["default"], "permissions" => []
        ]);
        $this->ranks->save();
    }

    public function deleteRank(string $name) : void{
        $id = $this->requireRank($name);
        if($id === "default"){
            throw new DomainException("No puedes borrar el rango predeterminado.");
        }
        $this->ranks->remove($id);
        foreach($this->ranks->getAll() as $otherName => $data){
            if(is_array($data)){
                $data["inherits"] = array_values(array_filter($data["inherits"] ?? [], static fn($p) => $p !== $id));
                $this->ranks->set((string) $otherName, $data);
            }
        }
        $this->ranks->save();

        $profiles = $this->players->get("profiles", []);
        foreach($profiles as &$profile){
            if(is_array($profile) && ($profile["rank"] ?? "default") === $id){
                $profile["rank"] = "default";
            }
        }
        unset($profile);
        $this->players->set("profiles", $profiles);
        $this->players->save();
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
        $this->ranks->set($rank, $data);
        $this->ranks->save();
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
        $this->ranks->set($rank, $data);
        $this->ranks->save();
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

    /** @param array<string, bool> $visited
     *  @param array<string, bool> $stack
     *  @return array<string, bool>
     */
    private function inheritedPermissions(string $rank, array &$visited, array &$stack) : array{
        if(isset($stack[$rank])){
            throw new DomainException("Herencia circular de rangos: " . $rank);
        }
        if(isset($visited[$rank])){
            return [];
        }
        $stack[$rank] = true;
        $result = [];
        $data = $this->rankData($rank);
        foreach($data["inherits"] ?? [] as $parent){
            if(!is_string($parent) || !$this->hasRank($parent)){
                continue;
            }
            $result = array_replace($result, $this->inheritedPermissions($parent, $visited, $stack));
        }
        foreach($data["permissions"] ?? [] as $node => $value){
            if(is_string($node) && is_bool($value)){
                $result[$node] = $value;
            }
        }
        unset($stack[$rank]);
        $visited[$rank] = true;
        return $result;
    }

    /** @return array<string, bool> */
    private function effectivePermissions(string $name) : array{
        $visited = [];
        $stack = [];
        $permissions = $this->inheritedPermissions($this->getRank($name), $visited, $stack);
        $individual = $this->profile($name)["permissions"] ?? [];
        if(is_array($individual)){
            foreach($individual as $node => $value){
                if(is_string($node) && is_bool($value)){
                    $permissions[$node] = $value;
                }
            }
        }
        return $permissions;
    }

    public function attach(Player $player) : void{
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
