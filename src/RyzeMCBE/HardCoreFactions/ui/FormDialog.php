<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui;

use Closure;
use pocketmine\form\Form;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;

final class FormDialog implements Form{
    public function __construct(private array $body, private Closure $response){}
    public function jsonSerialize() : array{return $this->body;}
    public function handleResponse(Player $player, $data) : void{
        if($data === null){return;}
        if($this->body["type"] === "form"){
            if(!is_int($data) || !isset($this->body["buttons"][$data])){throw new FormValidationException("Invalid menu selection");}
        }elseif(!is_array($data) || !array_is_list($data) || count($data) !== count($this->body["content"])){
            throw new FormValidationException("Invalid form response");
        }else{
            foreach($this->body["content"] as $index => $field){
                if(($field["type"] ?? null) === "input" && !is_string($data[$index])){
                    throw new FormValidationException("Invalid input response");
                }
            }
        }
        ($this->response)($player, $data);
    }
}
