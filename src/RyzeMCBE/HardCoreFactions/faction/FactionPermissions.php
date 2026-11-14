<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use InvalidArgumentException;

/**
 * Internal role names remain compatible with existing faction SQL.
 * Guest = member, Captain = co-leader, Leader = leader.
 */
final class FactionPermissions{
    public const ROLES = [
        'leader' => 'Leader',
        'captain' => 'Captain',
        'guest' => 'Guest'
    ];
    public const ACTIONS = [
        'block-place' => ['Colocar bloques', 'stone'],
        'block-break' => ['Romper bloques', 'iron_pickaxe'],
        'containers' => ['Contenedores', 'chest'],
        'doors' => ['Puertas y portones', 'oak_door'],
        'deposit' => ['Depositar dinero', 'emerald'],
        'withdraw' => ['Retirar dinero', 'gold_ingot'],
        'invite' => ['Invitar jugadores', 'paper'],
        'kick' => ['Expulsar jugadores', 'iron_sword'],
        'claim' => ['Reclamar territorio', 'grass_block'],
        'promote' => ['Ascender a Captain', 'golden_helmet'],
        'demote' => ['Degradar a Guest', 'iron_helmet'],
        'focus' => ['Focus de faccion', 'compass'],
        'friendly-fire' => ['Permitir fuego amigo', 'blaze_powder']
    ];
    /** Compatible with previously hard-coded role permissions. */
    public const DEFAULTS = [
        'guest' => [
            'block-place'=>true,'block-break'=>true,'containers'=>true,'doors'=>true,
            'deposit'=>true,'withdraw'=>false,'invite'=>false,'kick'=>false,
            'claim'=>false,'promote'=>false,'demote'=>false,'focus'=>true,'friendly-fire'=>true
        ],
        'captain' => [
            'block-place'=>true,'block-break'=>true,'containers'=>true,'doors'=>true,
            'deposit'=>true,'withdraw'=>true,'invite'=>true,'kick'=>true,
            'claim'=>true,'promote'=>false,'demote'=>false,'focus'=>true,'friendly-fire'=>true
        ],
        'leader' => [
            'block-place'=>true,'block-break'=>true,'containers'=>true,'doors'=>true,
            'deposit'=>true,'withdraw'=>true,'invite'=>true,'kick'=>true,
            'claim'=>true,'promote'=>true,'demote'=>true,'focus'=>true,'friendly-fire'=>true
        ]
    ];

    /** @param array<string,mixed> $values */
    public static function defaults(array $values) : array{
        $defaults=self::DEFAULTS;
        foreach(['guest','captain'] as $role){
            $settings=$values[$role]??[];
            if(!is_array($settings)){throw new InvalidArgumentException('Configuracion de faction-settings.yml invalida: '.$role);}
            foreach($settings as $key=>$enabled){
                if(!isset(self::ACTIONS[$key]) || !is_bool($enabled)){
                    throw new InvalidArgumentException('Permiso de faccion invalido: '.$role.'.'.$key);
                }
                $defaults[$role][$key]=$enabled;
            }
        }
        // Leader is the immutable owner: its administrative privileges cannot be removed.
        return $defaults;
    }
}
