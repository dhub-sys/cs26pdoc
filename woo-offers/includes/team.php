<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Operators: the WordPress users who may sign in to the app. */
final class Team
{
    /** Always in this order, so that adding a person does not change the colour of the others. After the eighth, grey. */
    const COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

    private static ?array $all = null;

    /** @return array<int, array{id:int,name:string,email:string,initials:string,color:string}> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            $roles = Settings::access()['roles'];
            foreach ($roles ? get_users(['role__in' => $roles, 'orderby' => 'ID', 'number' => 200]) : [] as $n => $u) {
                self::$all[$u->ID] = self::person($u, self::COLORS[$n] ?? '#667085');
            }
        }
        return self::$all;
    }

    private static function person(\WP_User $u, string $color): array
    {
        $w = preg_split('/\s+/u', trim($u->display_name));
        return ['id' => $u->ID, 'name' => $u->display_name, 'email' => $u->user_email, 'initials' => mb_strtoupper(mb_substr($w[0], 0, 1) . mb_substr($w[1] ?? '', 0, 1)), 'color' => $color];
    }

    /** Also people who left: their finished work keeps their name. */
    public static function get(int $id): array
    {
        if (isset(self::all()[$id])) {
            return self::all()[$id];
        }
        $u = $id ? get_userdata($id) : false;
        return $u ? self::person($u, '#667085') : ['id' => $id, 'name' => $id ? 'Πρώην χρήστης' : 'Σύστημα', 'email' => '', 'initials' => '–', 'color' => '#667085'];
    }

    /** Address for messages; empty for people who may not sign in any more. */
    public static function email(int $id): string { return self::all()[$id]['email'] ?? ''; }
}
