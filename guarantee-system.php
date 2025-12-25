<?php
/*
Plugin Name: سیستم گارانتی پیشرفته
Description: ثبت، ویرایش و استعلام گارانتی با پیامک و پیشخوان حرفه‌ای (تاریخ شمسی، جستجو و فرم مدیر)
Version: 3.6
Author: شما
*/

if (!defined('ABSPATH')) exit;

/* جدول گارانتی */
function create_guarantee_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . "guarantees";
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        serial_tv varchar(100) NOT NULL,
        serial_warranty varchar(100) NOT NULL,
        warranty_type varchar(50) NOT NULL DEFAULT 'نقره‌ای',
        full_name varchar(255) NOT NULL,
        phone varchar(20) NOT NULL,
        install_date date NOT NULL,
        start_date date NOT NULL,
        end_date date NOT NULL,
        installer_id bigint(20) NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'active',
        PRIMARY KEY  (id)
    ) $charset_collate;";
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}
register_activation_hook(__FILE__, 'create_guarantee_table');

/* نقش نصاب */
add_action('init', function () {
    if(!get_role('installers')) add_role('installers', 'نصاب', ['read'=>true]);
});

/* تبدیل تاریخ میلادی به شمسی */
function guarantee_gregorian_to_jalali($gDate){
    $g = explode('-', $gDate);
    $gy = intval($g[0]);
    $gm = intval($g[1]);
    $gd = intval($g[2]);
    $g_days_in_month = array(31,28,31,30,31,30,31,31,30,31,30,31);
    $j_days_in_month = array(31,31,31,31,31,31,30,30,30,30,30,29);
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + intval(($gy2 + 3)/4) - intval(($gy2 + 99)/100) + intval(($gy2 + 399)/400) + $gd;
    for($i=0;$i < $gm-1;$i++) $days += $g_days_in_month[$i];
    $jy = -1595 + (33 * intval($days/12053));
    $days %= 12053;
    $jy += 4 * intval($days/1461);
    $days %= 1461;
    if($days > 365){
        $jy += intval(($days-1)/365);
        $days = ($days-1)%365;
    }
    for($i=0;$i < 11 && $days >= $j_days_in_month[$i]; $i++) $days -= $j_days_in_month[$i];
    $jm = $i+1;
    $jd = $days+1;
    return sprintf("%04d/%02d/%02d",$jy,$jm,$jd);
}

/* ارسال پیامک */
function guarantee_send_sms($phone, $serial, $type, $start, $end){
    $api_key = '4da65215-157e-4cad-9595-5237d91baf8c';
    $message =
        "گارانتی شما فعال شد ✅\n".
        "نوع: $type\n".
        "سریال: $serial\n".
        "شروع: $start\n".
        "انقضا: $end";
    wp_remote_post('https://api.melipayamak.com/api/send/simple', [
        'body'=>[
            'apikey'=>$api_key,
            'mobile'=>$phone,
            'text'=>$message
        ]
    ]);
}

/* بارگذاری JS و CSS کتابخانه تقویم */
add_action('admin_enqueue_scripts', function($hook){
    wp_enqueue_script('jquery');
    wp_enqueue_script('persian-date-js', plugin_dir_url(__FILE__).'persian-date.min.js', ['jquery'], null, true);
    wp_enqueue_script('persian-datepicker-js', plugin_dir_url(__FILE__).'persian-datepicker.min.js', ['jquery','persian-date-js'], null, true);
    wp_enqueue_style('persian-datepicker-css', plugin_dir_url(__FILE__).'persian-datepicker.min.css');
});

/* فعال سازی تقویم روی تمام فیلدها */
function guarantee_datepicker_script(){
    ?>
    <script>
    jQuery(document).ready(function($){
        // فرم ثبت جدید
        var newInput = $('#install_date_new');
        if(newInput.length){
            newInput.persianDatepicker({
                format: 'YYYY/MM/DD',
                observer: true,
                autoClose: true,
                calendar: { persian: true, locale: 'fa' },
                initialValue: false
            });
        }

        // فرم‌های ویرایش
        $('input.persian-datepicker-field[id^="install_date_edit_"]').each(function(){
            var el = $(this);
            if(el.length){
                el.persianDatepicker({
                    format: 'YYYY/MM/DD',
                    observer: true,
                    autoClose: true,
                    calendar: { persian: true, locale: 'fa' },
                    initialValue: false
                });
            }
        });
    });
    </script>
    <?php
}
add_action('admin_footer', 'guarantee_datepicker_script');

/* منوی پیشخوان */
add_action('admin_menu', function() {
    add_menu_page('گارانتی‌ها','گارانتی‌ها','manage_options','guarantees_admin','guarantees_list_page','dashicons-clipboard',6);
    add_submenu_page('guarantees_admin','لیست گارانتی‌ها','لیست گارانتی‌ها','manage_options','guarantees_list','guarantees_list_page');
    add_submenu_page('guarantees_admin','ثبت گارانتی جدید','ثبت گارانتی جدید','manage_options','guarantees_new','guarantees_new_page');
    remove_submenu_page('guarantees_admin','guarantees_admin');
});

/* فرم ثبت گارانتی جدید */
function guarantees_new_page() {
    global $wpdb;
    $table = $wpdb->prefix . 'guarantees';
    $message = '';

    if(isset($_POST['save_guarantee_id'])){
        $serial_tv = sanitize_text_field($_POST['serial_tv']);
        $serial_warranty = sanitize_text_field($_POST['serial_warranty']);
        $full_name = sanitize_text_field($_POST['full_name']);
        $phone = sanitize_text_field($_POST['phone']);
        $install_date = sanitize_text_field($_POST['install_date']);
        $warranty_type = sanitize_text_field($_POST['warranty_type']);
        if(!$warranty_type) $warranty_type='نقره‌ای';
        $months = ($warranty_type=='ویژه')?12:18;

        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE serial_warranty=%s",$serial_warranty));
        if($exists){
            $message = '<div style="color:red;font-weight:bold;margin-bottom:10px">❌ این سریال گارانتی قبلاً ثبت شده است</div>';
        } else {
            $start_date = $install_date;
            $end_date = date('Y-m-d', strtotime("+$months months", strtotime($install_date)));
            $wpdb->insert($table,[
                'serial_tv'=>$serial_tv,
                'serial_warranty'=>$serial_warranty,
                'warranty_type'=>$warranty_type,
                'full_name'=>$full_name,
                'phone'=>$phone,
                'install_date'=>$install_date,
                'start_date'=>$start_date,
                'end_date'=>$end_date,
                'installer_id'=>get_current_user_id(),
                'status'=>'active'
            ]);
            guarantee_send_sms($phone,$serial_warranty,$warranty_type,$start_date,$end_date);
            $message = '<div style="color:green;font-weight:bold;margin-bottom:10px">✅ گارانتی با موفقیت ثبت شد</div>';
        }
    }

    ?>
    <div class="wrap">
        <h1>ثبت گارانتی جدید</h1>
        <?= $message ?>
        <form method="post" style="max-width:400px">
            <input type="text" name="serial_tv" placeholder="سریال تلویزیون" required><br><br>
            <input type="text" name="serial_warranty" placeholder="سریال گارانتی" required><br><br>
            <input type="text" name="full_name" placeholder="نام و نام خانوادگی" required><br><br>
            <input type="text" name="phone" placeholder="شماره موبایل مشتری" required><br><br>
            <input type="text" id="install_date_new" class="persian-datepicker-field" name="install_date" placeholder="تاریخ نصب" required readonly><br><br>
            <label><input type="radio" name="warranty_type" value="ویژه"> ویژه ۱۲ ماه</label><br>
            <label><input type="radio" name="warranty_type" value="نقره‌ای" checked> نقره‌ای ۱۸ ماه</label><br><br>
            <input type="submit" name="save_guarantee_id" value="ثبت گارانتی">
        </form>
    </div>
    <?php
}

/* فرم لیست و ویرایش گارانتی */
function guarantees_list_page() {
    global $wpdb;
    $table = $wpdb->prefix . 'guarantees';
    $message = '';
    $search = '';
    if(isset($_GET['search'])) $search = sanitize_text_field($_GET['search']);

    if(isset($_POST['update_guarantee_id'])){
        $id = intval($_POST['update_guarantee_id']);
        $serial_tv = sanitize_text_field($_POST['serial_tv']);
        $serial_warranty = sanitize_text_field($_POST['serial_warranty']);
        $full_name = sanitize_text_field($_POST['full_name']);
        $phone = sanitize_text_field($_POST['phone']);
        $install_date = sanitize_text_field($_POST['install_date']);
        $warranty_type = sanitize_text_field($_POST['warranty_type']);
        if(!$warranty_type) $warranty_type='نقره‌ای';
        $months = ($warranty_type=='ویژه')?12:18;

        $wpdb->update($table,[
            'serial_tv'=>$serial_tv,
            'serial_warranty'=>$serial_warranty,
            'full_name'=>$full_name,
            'phone'=>$phone,
            'install_date'=>$install_date,
            'warranty_type'=>$warranty_type,
            'start_date'=>$install_date,
            'end_date'=>date('Y-m-d', strtotime("+$months months", strtotime($install_date)))
        ],['id'=>$id]);

        $message = '<div style="color:green;font-weight:bold;margin-bottom:10px">✅ گارانتی با موفقیت ویرایش شد</div>';
    }

    $query = "SELECT * FROM $table";
    if($search){
        $like = '%'.$wpdb->esc_like($search).'%';
        $query .= $wpdb->prepare(" WHERE serial_tv LIKE %s OR serial_warranty LIKE %s OR full_name LIKE %s OR phone LIKE %s",$like,$like,$like,$like);
    }
    $query .= " ORDER BY id DESC";
    $rows = $wpdb->get_results($query);

    ?>
    <div class="wrap">
        <h1>لیست گارانتی‌ها</h1>
        <?= $message ?>
        <form method="get" style="margin-bottom:15px">
            <input type="hidden" name="page" value="guarantees_list">
            <input type="text" name="search" placeholder="جستجو ..." value="<?= esc_attr($search) ?>">
            <input type="submit" value="جستجو">
        </form>

        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>نام مشتری</th>
                    <th>شماره موبایل</th>
                    <th>سریال تلویزیون</th>
                    <th>سریال گارانتی</th>
                    <th>نوع گارانتی</th>
                    <th>تاریخ نصب</th>
                    <th>شروع</th>
                    <th>انقضا</th>
                    <th>وضعیت</th>
                    <th>ویرایش</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($rows as $row):
                $status = ($row->end_date >= date('Y-m-d')) ? 'فعال ✅' : 'منقضی ❌'; ?>
                <tr>
                    <td><?= $row->id ?></td>
                    <td><?= $row->full_name ?></td>
                    <td><?= $row->phone ?></td>
                    <td><?= $row->serial_tv ?></td>
                    <td><?= $row->serial_warranty ?></td>
                    <td><?= $row->warranty_type ?></td>
                    <td><?= guarantee_gregorian_to_jalali($row->install_date) ?></td>
                    <td><?= guarantee_gregorian_to_jalali($row->start_date) ?></td>
                    <td><?= guarantee_gregorian_to_jalali($row->end_date) ?></td>
                    <td><?= $status ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="edit_id" value="<?= $row->id ?>">
                            <input type="submit" value="ویرایش">
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php
        if(isset($_POST['edit_id'])){
            $edit_id = intval($_POST['edit_id']);
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$edit_id));
            if($row):
        ?>
        <h2 id="edit_form_<?= $row->id ?>">ویرایش گارانتی #<?= $row->id ?></h2>
        <form method="post" style="max-width:400px">
            <input type="hidden" name="update_guarantee_id" value="<?= $row->id ?>">
            <input type="text" name="serial_tv" value="<?= esc_attr($row->serial_tv) ?>" placeholder="سریال تلویزیون" required><br><br>
            <input type="text" name="serial_warranty" value="<?= esc_attr($row->serial_warranty) ?>" placeholder="سریال گارانتی" required><br><br>
            <input type="text" name="full_name" value="<?= esc_attr($row->full_name) ?>" placeholder="نام و نام خانوادگی" required><br><br>
            <input type="text" name="phone" value="<?= esc_attr($row->phone) ?>" placeholder="شماره موبایل مشتری" required><br><br>
            <input type="text" id="install_date_edit_<?= $row->id ?>" class="persian-datepicker-field" name="install_date" value="<?= esc_attr($row->install_date) ?>" placeholder="تاریخ نصب" required readonly><br><br>
            <label><input type="radio" name="warranty_type" value="ویژه" <?= $row->warranty_type=='ویژه'?'checked':'' ?>> ویژه ۱۲ ماه</label><br>
            <label><input type="radio" name="warranty_type" value="نقره‌ای" <?= $row->warranty_type=='نقره‌ای'?'checked':'' ?>> نقره‌ای ۱۸ ماه</label><br><br>
            <input type="submit" value="ثبت تغییرات">
        </form>
        <?php
            endif;
        }
        ?>
        
    </div>
    <?php
}

/* شورتکد ثبت گارانتی */
add_shortcode('guarantee_register', 'guarantee_register_shortcode');
function guarantee_register_shortcode(){
    ob_start();
    guarantees_new_page();
    return ob_get_clean();
}
?>
