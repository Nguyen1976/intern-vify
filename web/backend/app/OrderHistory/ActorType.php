<?php

namespace App\OrderHistory;

/**
 * US5 · BE-1: ai đã gây ra thay đổi.
 *
 * Chỉ lưu LOẠI + ID, không lưu tên: lấy tên nhân viên (StaffMember) cần scope read_users,
 * chỉ có trên Shopify Plus — đã chốt bỏ qua.
 */
enum ActorType: string
{
    case Staff = 'staff';     // nhân viên trong Shopify Admin (actor_id = GID StaffMember)
    case App = 'app';         // một app khác (actor_id = GID App)
    case System = 'system';   // Shopify tự làm, vd huỷ do thanh toán thất bại
    case Unknown = 'unknown'; // webhook không cho biết ai (vd orders/updated)

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
