<?php
/**
 * Customer-return rectifying invoice. Amounts are negative and linked to
 * the original issued invoice and a specific WooCommerce refund.
 */
defined( 'ABSPATH' ) || exit;
$doc = (array) ( $snapshot['document'] ?? array() );
$order = (array) ( $snapshot['order'] ?? array() );
$seller = (array) ( $snapshot['seller'] ?? array() );
$buyer = (array) ( $snapshot['billing'] ?? array() );
$rect = (array) ( $snapshot['rectification'] ?? array() );
$refund = (array) ( $snapshot['refund'] ?? array() );
$totals = (array) ( $snapshot['totals'] ?? array() );
$tax_lines = (array) ( $snapshot['tax_lines'] ?? array() );
$items = (array) ( $snapshot['rectification_items'] ?? array() );
$tax_rate = isset( $tax_lines[0]['rate_percent'] ) ? number_format_i18n( (float) $tax_lines[0]['rate_percent'], 2 ) . ' %' : (string) ( $tax_lines[0]['label'] ?? '0 %' );
$currency = (string) ( $order['currency'] ?? 'EUR' );
$money = static function ( $value ) use ( $currency ) {
    if ( function_exists( 'wc_price' ) ) {
        return html_entity_decode( wp_strip_all_tags( wc_price( (float) $value, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
    }
    return number_format( (float) $value, 2, ',', '.' ) . ' ' . $currency;
};
$buyer_name = trim( (string) ( $buyer['company'] ?? '' ) );
if ( '' === $buyer_name ) {
    $buyer_name = trim( (string) ( $buyer['first_name'] ?? '' ) . ' ' . (string) ( $buyer['last_name'] ?? '' ) );
}
?><!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;color:#222;font-size:10px;line-height:1.45}
h1{font-size:20px;margin:0 0 8px}h2{font-size:12px;margin:18px 0 6px}
.meta{color:#555;margin-bottom:18px}.cols{width:100%;border-collapse:collapse}.cols td{width:50%;vertical-align:top;padding:8px;border:1px solid #ddd}
table.lines{width:100%;border-collapse:collapse;margin-top:20px}table.lines th,table.lines td{padding:8px;border-bottom:1px solid #ddd;text-align:left}
.num{text-align:right!important}.total{font-size:14px;font-weight:bold}.note{margin-top:20px;padding:10px;background:#f4f4f4}
</style></head><body>
<h1><?php echo esc_html( $doc['title'] ?? __( 'RECTIFYING INVOICE — CUSTOMER RETURN', 'taxocommerce-facturacion' ) ); ?></h1>
<p class="meta"><?php echo esc_html( (string) ( $doc['number'] ?? '' ) ); ?> · <?php echo esc_html( (string) ( $doc['issued_at'] ?? '' ) ); ?></p>
<table class="cols"><tr><td><strong><?php echo esc_html__( 'Seller', 'taxocommerce-facturacion' ); ?></strong><br>
<?php echo esc_html( (string) ( $seller['name'] ?? '' ) ); ?><br><?php echo esc_html( (string) ( $seller['tax_id'] ?? '' ) ); ?><br><?php echo esc_html( (string) ( $seller['address'] ?? '' ) ); ?></td>
<td><strong><?php echo esc_html__( 'Customer', 'taxocommerce-facturacion' ); ?></strong><br>
<?php echo esc_html( $buyer_name ); ?><br><?php echo esc_html( (string) ( $buyer['tax_id'] ?? '' ) ); ?><br><?php echo esc_html( (string) ( $buyer['address_1'] ?? '' ) ); ?><br><?php echo esc_html( (string) ( $buyer['address_2'] ?? '' ) ); ?><br><?php echo esc_html( trim( (string) ( $buyer['postcode'] ?? '' ) . ' ' . (string) ( $buyer['city'] ?? '' ) ) ); ?><br><?php echo esc_html( (string) ( $buyer['country'] ?? '' ) ); ?></td></tr></table>
<h2><?php echo esc_html__( 'Original invoice and refund', 'taxocommerce-facturacion' ); ?></h2>
<p><?php echo esc_html__( 'Original invoice:', 'taxocommerce-facturacion' ); ?> <strong><?php echo esc_html( (string) ( $rect['original_number'] ?? '' ) ); ?></strong> (<?php echo esc_html( (string) ( $rect['original_issued_at'] ?? '' ) ); ?>)<br>
<?php echo esc_html__( 'WooCommerce order:', 'taxocommerce-facturacion' ); ?> #<?php echo esc_html( (string) ( $order['id'] ?? '' ) ); ?><br>
<?php echo esc_html__( 'WooCommerce refund:', 'taxocommerce-facturacion' ); ?> #<?php echo esc_html( (string) ( $refund['id'] ?? $rect['refund_id'] ?? '' ) ); ?><br>
<?php echo esc_html__( 'Refund date:', 'taxocommerce-facturacion' ); ?> <?php echo esc_html( (string) ( $refund['date'] ?? '' ) ); ?></p>
<table class="lines"><thead><tr><th><?php echo esc_html__( 'Description', 'taxocommerce-facturacion' ); ?></th><th class="num"><?php echo esc_html__( 'Quantity', 'taxocommerce-facturacion' ); ?></th><th class="num"><?php echo esc_html__( 'Taxable base', 'taxocommerce-facturacion' ); ?></th><th class="num"><?php echo esc_html__( 'VAT rate', 'taxocommerce-facturacion' ); ?></th><th class="num"><?php echo esc_html__( 'VAT', 'taxocommerce-facturacion' ); ?></th><th class="num"><?php echo esc_html__( 'Total', 'taxocommerce-facturacion' ); ?></th></tr></thead>
<tbody><?php foreach ( $items as $item ) : ?><tr>
<td><?php echo esc_html( (string) ( $item['name'] ?? '' ) ); ?><?php if ( ! empty( $item['sku'] ) ) : ?><br><small><?php echo esc_html( (string) $item['sku'] ); ?></small><?php endif; ?></td>
<td class="num"><?php echo esc_html( (string) ( $item['quantity'] ?? 1 ) ); ?></td>
<td class="num"><?php echo esc_html( $money( $item['base'] ?? 0 ) ); ?></td>
<td class="num"><?php echo esc_html( $tax_rate ); ?></td>
<td class="num"><?php echo esc_html( $money( $item['tax'] ?? 0 ) ); ?></td>
<td class="num"><?php echo esc_html( $money( $item['gross'] ?? 0 ) ); ?></td>
</tr><?php endforeach; ?></tbody>
<tfoot><tr><td colspan="5" class="num total"><?php echo esc_html__( 'Rectified total', 'taxocommerce-facturacion' ); ?></td><td class="num total"><?php echo esc_html( $money( $totals['total'] ?? 0 ) ); ?></td></tr></tfoot></table>
<div class="note"><strong><?php echo esc_html__( 'Reason for rectification', 'taxocommerce-facturacion' ); ?>:</strong><br><?php echo nl2br( esc_html( (string) ( $rect['reason'] ?? '' ) ) ); ?></div>
<p><?php echo esc_html__( 'This rectifying invoice documents the customer return and must be kept together with the original invoice. The original invoice remains unchanged. The actual refund payment is recorded separately in Treasury.', 'taxocommerce-facturacion' ); ?></p>
</body></html>