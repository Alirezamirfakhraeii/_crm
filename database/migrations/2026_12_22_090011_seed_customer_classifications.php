<?php

declare(strict_types=1);

/**
 * گزینه‌های کاربردی دسته‌بندی و منابع جذب آسا.
 * فقط تعریف گزینه‌هاست؛ هیچ مشتری نمونه ایجاد نمی‌کند و نام/تنظیم موجود را بازنویسی نمی‌کند.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $types=[
            'retail_consumer'=>'مصرف‌کننده نهایی','retailer'=>'فروشگاه','wholesaler'=>'عمده‌فروش',
            'distributor'=>'توزیع‌کننده','hypermarket'=>'هایپرمارکت','corporate'=>'مشتری سازمانی','intermediary'=>'واسطه',
            'export'=>'مشتری صادراتی','other'=>'سایر',
        ];
        $sources=['website'=>'وب‌سایت','instagram'=>'اینستاگرام','whatsapp'=>'واتساپ','telegram'=>'تلگرام',
            'rubika'=>'روبیکا','phone'=>'تماس تلفنی','walk_in'=>'مراجعه حضوری','referral'=>'معرفی'];
        foreach (['customer_types'=>$types,'customer_sources'=>$sources] as $table=>$items) {
            $sort=10;
            foreach ($items as $code=>$name) {
                DB::table($table)->insertOrIgnore(['code'=>$code,'name'=>$name,'sort_order'=>$sort,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
                $sort+=10;
            }
        }
    }

    /** حذف گزینه‌های طبقه‌بندی در rollback ممکن است ارتباط مشتریان واقعی را بشکند؛ عمداً حذف نمی‌شود. */
    public function down(): void {}
};
