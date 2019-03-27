<?php
$text_align = is_rtl() ? 'right' : 'left';
$pan_id = get_post_meta( $order->id , 'pan_id', true);

if (!empty ($pan_id) ) { ?>

    <div style="margin-bottom: 40px;">
        <table class="td" cellspacing="0" cellpadding="6"
               style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;" border="1">
            <tbody>
            <tr>
                <th class="td" scope="row" colspan="2"
                    style="text-align:<?php echo esc_attr($text_align); ?>;"><?php echo wp_kses_post('Payment reference'); ?></th>
                <td class="td"
                    style="text-align:<?php echo esc_attr($text_align); ?>;"><?php echo wp_kses_post($pan_id); ?></td>
            </tr>
            </tbody>
        </table>
    </div>

<?php } ?>