<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

/** Command grammar only; gameplay and final authorization remain in the managers. */
final class CommandCatalog{
    private static function arg(string $name, string $type = "string", bool $optional = false, array $values = []) : array{
        return ["name" => $name, "type" => $type, "optional" => $optional, "values" => $values];
    }
    private static function sub(array $args = [], array $aliases = [], ?string $permission = null, bool $player = true, bool $op = false) : array{
        return ["args" => $args, "aliases" => $aliases, "permission" => $permission, "player" => $player, "op" => $op];
    }
    public static function definitions() : array{
        $a = self::arg(...); $s = self::sub(...);
        $player = $a("player", "player"); $faction = $a("faction", "faction"); $crate = $a("crate", "crate"); $kit = $a("kit", "kit"); $rank = $a("rank", "rank");
        $root = static fn(array $args = [], array $subs = [], bool $ingame = true, bool $op = false) : array => ["args" => $args, "subs" => $subs, "player" => $ingame, "op" => $op];
        $definitions = [];
        foreach(['staff','staffbuild','settings'] as $name){$definitions[$name]=$root();}
        $definitions['scoreboard']=$root(subs:['reload'=>$s(permission:'hardcorefactions.reload',player:false)],ingame:false);
        $definitions['prefix'] = $root(subs: [
            'npc' => $s([$a('action', 'enum', false, ['spawn', 'despawn', 'tp', 'teleport', 'setemote', 'setparticle', 'list']), $a('value', 'string', true)], permission: 'hardcorefactions.prefix.npc.admin') + [
                'variants' => [
                    [$a('action', 'enum', false, ['spawn', 'despawn', 'tp', 'teleport'])],
                    [$a('action', 'enum', false, ['setemote']), $a('emote', 'npc_emote', true)],
                    [$a('action', 'enum', false, ['setparticle']), $a('particle', 'npc_particle', true)],
                    [$a('action', 'enum', false, ['list']), $a('category', 'enum', true, ['emotes', 'particles'])]
                ]
            ]
        ]);
        $definitions['freeze']=$root([$player]);$definitions['sc']=$root([$a('message','text',true)]);
        foreach(['shop','sell'] as $name){$definitions[$name]=$root(subs:['edit'=>$s(permission:'hardcorefactions.shop.admin')]);}
        $definitions['ceshop'] = $root(subs: [
            'npc' => $s([$a('action', 'enum', false, ['spawn', 'despawn', 'tp', 'teleport', 'setemote', 'setparticle', 'list']), $a('value', 'string', true)], permission: 'hardcorefactions.ceshop.admin') + [
                'variants' => [
                    [$a('action', 'enum', false, ['spawn', 'despawn', 'tp', 'teleport'])],
                    [$a('action', 'enum', false, ['setemote']), $a('emote', 'npc_emote', true)],
                    [$a('action', 'enum', false, ['setparticle']), $a('particle', 'npc_particle', true)],
                    [$a('action', 'enum', false, ['list']), $a('category', 'enum', true, ['emotes', 'particles'])]
                ]
            ]
        ]);
        $definitions['leaderboard'] = $root([$a('type', 'enum', true, ['kills', 'kdr', 'kd', 'balance'])], ingame: false);
        $definitions['tops'] = $root(subs: [
            'spawn' => $s([$a('type', 'enum', false, ['kills', 'kdr', 'ftop', 'balance'])]),
            'kill' => $s(aliases: ['delete', 'remove']),
            'setemote' => $s([$a('type', 'enum', false, ['kills', 'kdr', 'ftop', 'balance']), $a('emote', 'npc_emote', true)]),
            'setparticle' => $s([$a('type', 'enum', false, ['kills', 'kdr', 'ftop', 'balance']), $a('particle', 'npc_particle', true)]),
            'list' => $s([$a('category', 'enum', true, ['emotes', 'particles'])])
        ], op: true);
        $definitions['money'] = $root(subs: [
            'give' => $s([$a('player', 'online'), $a('amount', 'amount')], player: false, op: true),
            'take' => $s([$a('player', 'online'), $a('amount', 'amount')], player: false, op: true)
        ], ingame: false);
        foreach(["god", "logout", "gkit", "endplayers", "netherplayers", "near", "tl", "feed", "autofeed", "craft", "enderchest", "brewer", "geffects", "clearentitys"] as $name){$definitions[$name] = $root(op: in_array($name, ["god", "geffects", "clearentitys"], true));}
        $definitions["abilities"] = $root(subs: [
            "giveall" => $s([$a("player", "online_all", true), $a("count", "key_amount", true)], permission: "hardcorefactions.abilities.admin", player: false),
            "give" => $s([$a("ability", "ability"), $player, $a("count", "key_amount", true)], permission: "hardcorefactions.abilities.admin", player: false),
            "npc" => $s([$a("action", "enum", false, ["spawn", "despawn", "tp", "teleport", "setemote", "setparticle", "list"]), $a("value", "string", true)], permission: "hardcorefactions.abilities.admin") + [
                "variants" => [
                    [$a("action", "enum", false, ["spawn", "despawn", "tp", "teleport"])],
                    [$a("action", "enum", false, ["setemote"]), $a("emote", "npc_emote", true)],
                    [$a("action", "enum", false, ["setparticle"]), $a("particle", "npc_particle", true)],
                    [$a("action", "enum", false, ["list"]), $a("category", "enum", true, ["emotes", "particles"])]
                ]
            ]
        ], ingame: false);
        $definitions["airdrops"] = $root(subs: [
            "give" => $s([$player, $a("count", "key_amount")], player: false),
            "giveall" => $s([$a("count", "key_amount")], player: false),
            "loot" => $s(),
            "item" => $s([$a("action", "enum", false, ["chance", "command"]), $a("value", "text")])
        ], ingame: false);
        $definitions["hcf"] = $root(subs: ["reload" => $s(permission: "hardcorefactions.reload", player: false)], ingame: false);
        $definitions["players"] = $root(ingame: false);
        $definitions["listranks"] = $root(ingame: false);
        $definitions["spawn"] = $root([$a("player", "player", true)]);
        $definitions["tpa"] = $root([$a("target", "enum", false, ["all"])], op: true);
        $definitions["opclaim"] = $root([$a("name", "zone", true)]);
        $definitions["pay"] = $root([$player, $a("amount", "amount")]);
        $definitions["rb"] = $root([$player]);
        $definitions["rename"] = $root([$a("name_or_lore", "text")]);
        $definitions["fix"] = $root([$a("mode", "enum", true, ["all", "hand"]), $a("player", "player", true)]);
        $definitions["holo"] = $root(subs: ["tphere" => $s()], op: true);
        $definitions["pvp"] = $root(subs: ["enable" => $s()]);
        foreach(["sotw", "eotw", "keyall"] as $name){$definitions[$name] = $root(subs: ["on" => $s([$a("time", "duration")], player: false), "off" => $s(player: false)], ingame: false);}
        $definitions["rank"] = $root([$a("player", "player", true)], ingame: false);
        $definitions["setrank"] = $root([$player, $rank], ingame: false);
        $definitions["addrank"] = $root([$a("rank"), $a("prefix", "text", true)], ingame: false);
        $definitions["delrank"] = $root([$rank], ingame: false);
        $bool = $a("value", "enum", false, ["true", "false", "yes", "no", "1", "0", "allow", "deny"]);
        $definitions["setgperm"] = $root([$rank, $a("permission", "permission"), $bool], ingame: false);
        $definitions["unsetgperm"] = $root([$rank, $a("permission", "permission")], ingame: false);
        $definitions["setuperm"] = $root([$player, $a("permission", "permission"), $bool], ingame: false);
        $definitions["unsetuperm"] = $root([$player, $a("permission", "permission")], ingame: false);
        $category = $a('category','category');
        $kitPublic=$root([$a('kit_or_category','kit_choice',true)],subs:[
            'preview'=>$s([$kit]),'cooldowns'=>$s()
        ]);
        $definitions['gkit']=$kitPublic;
        $definitions['kit']=$kitPublic;
        $definitions['kit']['subs'] += [
            'create'=>$s([$a('name'),$a('permission','permission'),$a('format','text')],permission:'hardcorefactions.kit.admin',op:true),
            'delete'=>$s([$kit],permission:'hardcorefactions.kit.admin',op:true),
            'edit'=>$s([$kit,$a('field','enum',false,['items','permission','format']),$a('value','text',true)],permission:'hardcorefactions.kit.admin',op:true)
        ];
        $admin=[
            'create'=>$s([$a('name'),$category,$a('seconds','integer'),$a('permission','permission')]),
            'list'=>$s([$a('category','category',true)],player:false),
            'setcooldown'=>$s([$kit,$a('seconds','integer')],player:false),
            'setcategory'=>$s([$kit,$category],player:false),
            'setpermission'=>$s([$kit,$a('permission','permission')],player:false),
            'setdisplay'=>$s([$kit,$a('text','text')],player:false),
            'setdescription'=>$s([$kit,$a('text','text')],player:false),
            'resetcooldowns'=>$s([$player],player:false),'layout'=>$s([$category]),
            'setsize'=>$s([$category,$a('rows','enum',false,['3','6'])],player:false),
            'settitle'=>$s([$category,$a('title','text')],player:false),'refresh'=>$s(player:false),
            'category'=>$s([$a('action','enum',false,['create','edit','delete','list','seticon','enable','disable','layout','setsize','settitle']),$a('value','text',true)],player:false)+[
                'variants'=>[
                    [$a('action','enum',false,['create']),$a('name'),$a('title','text')],
                    [$a('action','enum',false,['edit','delete','seticon','enable','disable']),$category],
                    [$a('action','enum',false,['list','layout'])],
                    [$a('action','enum',false,['setsize']),$a('rows','enum',false,['3','6'])],
                    [$a('action','enum',false,['settitle']),$a('title','text')]
                ]
            ]
        ];
        foreach(['save','edit','delete','seticon','enable','disable','resetglobal'] as $action){$admin[$action]=$s([$kit],player:!in_array($action,['enable','disable','resetglobal'],true));}
        foreach(['give','giveforce','resetcooldown'] as $action){$admin[$action]=$s([$player,$kit],player:false);}
        $definitions['kitadmin']=$root(subs:$admin,ingame:false,op:true);
        $definitions['crate']=$root(subs:[
            'create'=>$s([$a('name','string',true),$a('color','string',true),$a('rewards','integer',true),$a('menu','enum',true,['HOPPER','CHEST','DOUBLE_CHEST','1','2','3'])]),
            'list'=>$s(player:false),'effects'=>$s(player:false),'place'=>$s([$crate]),'remove'=>$s([$a('namecrate','crate_choice')],player:false),'delete'=>$s([$crate],player:false),
            'preview'=>$s([$crate]),'items'=>$s([$crate]),'info'=>$s([$crate],player:false),
            'probability'=>$s([$a('weight','number')]),'set_chance'=>$s([$a('weight','number')]),'reload'=>$s(player:false),
            'edit'=>$s([$a('field','crate_field'),$a('namecrate','crate_choice'),$a('value','text',true)],player:false)+[
                'variants'=>[
                    [$a('field','enum',false,['content','keyitem']),$a('namecrate','crate_choice')],
                    [$a('field','enum',false,['rewards']),$a('namecrate','crate_choice'),$a('amount','integer')],
                    [$a('field','enum',false,['hologram']),$a('namecrate','crate_choice'),$a('lines','text')],
                    [$a('field','enum',false,['effect']),$a('namecrate','crate_choice'),$a('effect','enum',false,\RyzeMCBE\HardCoreFactions\crate\CrateManager::EFFECTS)]
                ]
            ]
        ],ingame:false,op:true);
        $definitions['crateitem']=$root(subs:[
            'setname'=>$s([$a('name','text')]),'setlore'=>$s([$a('lore','text')]),
            'setcommand'=>$s([$a('mode','enum',false,['PLAYER','CONSOLE']),$a('command','text')]),
            'clearcommands'=>$s(),'setdecorative'=>$s(),'clearflags'=>$s()
        ],op:true);
        $definitions['key']=$root(subs:[
            'give'=>$s([$a('crate_or_player','key_target'),$a('amount_or_crate','key_value'),$a('player_or_amount','string',true)],player:false)+[
                'variants'=>[[$crate,$a('amount','key_amount'),$player],[$a('player','online_all'),$crate,$a('amount','key_amount')],[$crate,$a('amount','key_amount')]]
            ],'giveall'=>$s([$crate,$a('amount','key_amount',true)],player:false)
        ],ingame:false);
        $definitions['prizes']=$root();
        $definitions['pouch']=$root(subs:['give'=>$s([$a('player','online'),$a('tier','enum',false,['I','II','III','IV','V']),$a('count','key_amount')],permission:'hardcorefactions.pouch.admin',player:false)],ingame:false);
        $definitions['ppackage']=$root(subs:[
            'give'=>$s([$player,$a('amount','key_amount',true)],player:false),'giveall'=>$s([$a('amount','key_amount',true)],player:false),
            'edit'=>$s(),'preview'=>$s(),'probability'=>$s([$a('weight','number')])
        ],ingame:false,op:true);
        $definitions["reclaim"] = $root(subs: ["create" => $s(op: true), "list" => $s(op: true), "delete" => $s([$a("reclaim", "reclaim")], op: true), "get" => $s([$a("reclaim", "reclaim")], op: true), "info" => $s([$a("reclaim", "reclaim")], op: true)]);
        $definitions["koth"] = $root(subs: ["create" => $s([$a("name", "string", true)], op: true),
            "list" => $s(player: false), "start" => $s([$a("koth", "koth"), $a("time", "duration", true)], permission: "koth.start", player: false),
            "stop" => $s([$a("koth", "koth")], player: false, op: true), "delete" => $s([$a("koth", "koth")], player: false, op: true)], ingame: false);
        $arena = $a("arena", "conquest");
        $definitions["conquest"] = $root(subs: ["create" => $s([$a("name")], player: false, op: true),
            "setzone" => $s([$arena, $a("zone", "enum", false, ["red", "blue", "green", "yellow"])], op: true),
            "start" => $s([$arena], player: false, op: true), "stop" => $s(player: false, op: true),
            "delete" => $s([$arena], player: false, op: true), "list" => $s(player: false), "status" => $s(player: false)], ingame: false);
        $subs = [
            "create" => $s([$a("name")]), "rename" => $s([$a("name")]), "invite" => $s([$player]), "accept" => $s([$faction], ["join"]), "deny" => $s([$faction]), "invites" => $s(),
            "info" => $s([$a("faction_or_player", "faction_player", true)], ["who", "i", "show"], player: false),
            "list" => $s([$a("page", "integer", true)], player: false), "top" => $s([$a("page", "integer", true)], player: false),
            "leave" => $s(), "disband" => $s(), "kick" => $s([$player]), "promote" => $s([$player]), "demote" => $s([$player]),
            "claim" => $s(), "unclaim" => $s([$a("faction_or_zone", "zone", true)]), "map" => $s(), "sethome" => $s(), "home" => $s(), "stuck" => $s(),
            'rally'=>$s(),'unrally'=>$s(),'sort'=>$s(aliases:['filter']),'settings'=>$s(),
            "focus" => $s([$faction]), "unfocus" => $s(), "chat" => $s([$a("channel", "enum", false, ["public", "p", "faction", "f"])], ["c"]),
            "deposit" => $s([$a("amount", "amount_all")], ["d"]), "withdraw" => $s([$a("amount", "amount_all")], ["w"]),
            "setbalance" => $s([$faction, $a("amount", "balance")], permission: "faction.command.use", player: false),
            "setdtr" => $s([$faction, $a("dtr", "number")], permission: "faction.command.use", player: false),
            "setpoints" => $s([$faction, $a("points", "integer")], permission: "faction.command.use", player: false),
            "forcedisband" => $s([$faction], permission: "faction.command.use", player: false), "forceleave" => $s([$player], permission: "faction.command.use", player: false)
        ];
        foreach(["dtrall", "freezeall", "disbandall", "save"] as $name){$subs[$name] = $s(permission: "faction.command.use", player: false);}
        $definitions["f"] = $root(subs: $subs, ingame: false);
        return $definitions;
    }
}
