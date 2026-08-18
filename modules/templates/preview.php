<?php
require_once '../../config/config.php';
Auth::check();
$companyId  = Auth::companyId();
$templateId = (int)($_GET['id'] ?? 0);
$invoiceId  = (int)($_GET['invoice_id'] ?? 0);

$template = Database::fetchOne('SELECT * FROM invoice_templates WHERE id=? AND company_id=?', [$templateId, $companyId]);
if (!$template) die('<p style="font-family:sans-serif;color:red;padding:20px">Template not found.</p>');

$company  = Company::getCurrent();
$gstCfg   = Database::fetchOne('SELECT * FROM gst_settings WHERE company_id=?', [$companyId]);
$cur      = Currency::getBase($companyId);
$sym      = $cur['symbol'] ?? '₹';

// Demo invoice data
$invoice = ['party_name'=>'Demo Customer Pvt. Ltd.','party_gstin'=>'27AABCU9603R1ZX','address_line1'=>'123 Business Park, Andheri East','city'=>'Mumbai','state'=>'Maharashtra','pincode'=>'400069','state_code'=>'27','invoice_date'=>date('Y-m-d'),'due_date'=>date('Y-m-d',strtotime('+30 days')),'taxable_amount'=>50000,'cgst_amount'=>4500,'sgst_amount'=>4500,'igst_amount'=>0,'grand_total'=>59000,'narration'=>'Sample invoice for preview.'];
$invoiceNo = 'INV-'.date('Ymd').'-0001';
$items = [
    ['item_name'=>'Product A — Premium Edition','item_code'=>'ITEM-001','hsn_code'=>'8471','unit_symbol'=>'Nos','qty'=>10,'rate'=>2500,'discount_pct'=>0,'taxable_amount'=>25000,'cgst_rate'=>9,'sgst_rate'=>9,'igst_rate'=>0,'cgst_amount'=>2250,'sgst_amount'=>2250,'igst_amount'=>0,'total_amount'=>29500],
    ['item_name'=>'Annual Maintenance Service','item_code'=>'SVC-002','hsn_code'=>'9983','unit_symbol'=>'Svc','qty'=>1,'rate'=>25000,'discount_pct'=>0,'taxable_amount'=>25000,'cgst_rate'=>9,'sgst_rate'=>9,'igst_rate'=>0,'cgst_amount'=>2250,'sgst_amount'=>2250,'igst_amount'=>0,'total_amount'=>29500],
];

function numWords(float $n): string {
    $ones=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    if($n==0)return 'Zero'; $n=(int)$n; $w='';
    if($n>=10000000){$w.=numWords(floor($n/10000000)).' Crore ';$n%=10000000;}
    if($n>=100000){$w.=numWords(floor($n/100000)).' Lakh ';$n%=100000;}
    if($n>=1000){$w.=numWords(floor($n/1000)).' Thousand ';$n%=1000;}
    if($n>=100){$w.=$ones[floor($n/100)].' Hundred ';$n%=100;}
    if($n>=20){$w.=$tens[floor($n/10)].' ';$n%=10;}
    if($n>0)$w.=$ones[$n].' ';
    return trim($w);
}

$p = htmlspecialchars($template['primary_color']);
$a = htmlspecialchars($template['accent_color']);
$fs = (int)$template['font_size'];
$ff = htmlspecialchars($template['font_family']);
$typeTitle = match($template['template_type']) {'purchase_order'=>'PURCHASE ORDER','delivery_note'=>'DELIVERY CHALLAN','credit_note'=>'CREDIT NOTE','debit_note'=>'DEBIT NOTE',default=>'TAX INVOICE'};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?=$typeTitle?> — <?=htmlspecialchars($invoiceNo)?></title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:<?=$ff?>;font-size:<?=$fs?>pt;color:#333;background:#f5f5f5;padding:20px}
.page{background:#fff;width:<?=$template['orientation']==='landscape'?'297mm':'210mm'?>;min-height:<?=$template['orientation']==='landscape'?'210mm':'297mm'?>;margin:0 auto;padding:18mm 14mm;position:relative;box-shadow:0 4px 24px rgba(0,0,0,.12)}
<?php if($template['watermark_text']):?>.page::before{content:"<?=htmlspecialchars($template['watermark_text'])?>"; position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-45deg);font-size:80pt;color:rgba(0,0,0,.05);font-weight:bold;white-space:nowrap;pointer-events:none;z-index:0}<?php endif;?>
.content{position:relative;z-index:1}
.inv-header{background:<?=$a?>;color:#fff;padding:12px 16px;display:flex;justify-content:space-between;align-items:center;margin-bottom:0}
.inv-title{font-size:14pt;font-weight:bold;text-align:right}
.inv-meta{font-size:9pt;opacity:.85;text-align:right}
.parties{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:12px 0}
.party-box{border:1px solid #e5e7eb;border-radius:6px;padding:10px 12px}
.party-label{font-size:8pt;text-transform:uppercase;letter-spacing:.8px;color:<?=$p?>;font-weight:bold;border-bottom:2px solid <?=$p?>;padding-bottom:3px;margin-bottom:4px}
.party-name{font-weight:bold;font-size:<?=$fs+1?>pt}
.party-small{font-size:<?=$fs-2?>pt;color:#555;line-height:1.5}
table.items{width:100%;border-collapse:collapse;font-size:<?=$fs-1?>pt;margin:12px 0}
table.items th{background:<?=$p?>;color:#fff;padding:7px 8px;text-align:left;font-weight:500}
table.items th.r,table.items td.r{text-align:right}
table.items td{padding:6px 8px;border-bottom:1px solid #f0f0f0;vertical-align:top}
table.items tbody tr:nth-child(even) td{background:#fafafa}
table.items tfoot td{font-weight:bold;border-top:2px solid <?=$p?>;padding:7px 8px}
.bottom{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:12px}
.tax-tbl{width:100%;border-collapse:collapse;font-size:<?=$fs-2?>pt}
.tax-tbl th,.tax-tbl td{padding:4px 7px;border:1px solid #e5e7eb;text-align:center}
.tax-tbl th{background:#f8f8f8}
.totals-box{border:2px solid <?=$p?>;border-radius:6px;overflow:hidden}
.tot-row{display:flex;justify-content:space-between;padding:6px 12px;border-bottom:1px solid #f0f0f0;font-size:<?=$fs-1?>pt}
.tot-grand{background:<?=$a?>;color:#fff;font-weight:bold;font-size:<?=$fs+1?>pt;padding:10px 12px}
.words{margin-top:8px;font-size:<?=$fs-2?>pt;font-style:italic;color:#555}
.terms{margin-top:12px;font-size:<?=$fs-2?>pt;color:#555;border-top:1px solid #eee;padding-top:8px}
.sig-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-top:40px}
.sig-box{text-align:center;font-size:<?=$fs-1?>pt;color:#555}
.sig-line{border-top:1px solid #999;padding-top:5px}
.controls{position:fixed;top:20px;right:20px;display:flex;gap:8px;z-index:999}
.controls button{padding:8px 16px;border-radius:6px;border:none;cursor:pointer;font-size:13px;font-weight:500}
.btn-print{background:<?=$p?>;color:#fff}.btn-close2{background:#6b7280;color:#fff}
@media print{body{background:#fff;padding:0}.page{box-shadow:none;padding:10mm;width:100%}.controls{display:none!important}}
<?=$template['custom_css']??''?>
</style>
</head>
<body>
<div class="controls">
<button class="btn-print" onclick="window.print()">🖨 Print / PDF</button>
<button class="btn-close2" onclick="window.close()">✕ Close</button>
</div>
<div class="page"><div class="content">
<?=$template['header_html']??''?>
<!-- Header -->
<div class="inv-header">
<div>
<?php if($template['show_logo']&&!empty($company['logo'])):?><img src="<?=BASE_URL?>assets/uploads/<?=htmlspecialchars($company['logo'])?>" style="height:36px;display:block;margin-bottom:4px"><?php endif;?>
<div style="font-size:16pt;font-weight:bold"><?=htmlspecialchars($company['name']??'')?></div>
<?php if($template['show_company_addr']&&!empty($company['address'])):?>
<div style="font-size:9pt;opacity:.8;margin-top:2px"><?=htmlspecialchars($company['address'])?>
<?php if($template['show_gstin']&&!empty($gstCfg['gstin'])):?> | GSTIN: <?=htmlspecialchars($gstCfg['gstin'])?><?php endif;?></div>
<?php endif;?>
</div>
<div><div class="inv-title"><?=$typeTitle?></div>
<div class="inv-meta">No: <strong><?=htmlspecialchars($invoiceNo)?></strong><br>
Date: <?=date('d M Y',strtotime($invoice['invoice_date']))?><br>
Due: <?=date('d M Y',strtotime($invoice['due_date']))?></div></div>
</div>
<?php if($template['show_party_addr']):?>
<div class="parties">
<div class="party-box"><div class="party-label">Bill To</div>
<div class="party-name"><?=htmlspecialchars($invoice['party_name'])?></div>
<div class="party-small">
<?=htmlspecialchars($invoice['address_line1']??' ')?>
<?=!empty($invoice['city'])?', '.$invoice['city']:''?>
<?=!empty($invoice['state'])?', '.$invoice['state']:''?>
<?=!empty($invoice['pincode'])?' - '.$invoice['pincode']:''?>
<?php if($template['show_gstin']&&!empty($invoice['party_gstin'])):?><br>GSTIN: <?=htmlspecialchars($invoice['party_gstin'])?><?php endif;?>
</div></div>
<div class="party-box"><div class="party-label">Ship To</div>
<div class="party-name"><?=htmlspecialchars($invoice['party_name'])?></div>
<div class="party-small"><?=htmlspecialchars($invoice['address_line1']??'Same as billing')?>
<?=!empty($invoice['city'])?', '.$invoice['city']:''?>
</div></div>
</div>
<?php endif;?>
<!-- Items table -->
<table class="items">
<thead><tr>
<th style="width:30px">#</th><th>Item / Description</th>
<?php if($template['show_hsn']):?><th style="width:70px">HSN</th><?php endif;?>
<th class="r" style="width:60px">Qty</th><th class="r" style="width:80px">Rate</th>
<th class="r" style="width:90px">Taxable</th><th class="r" style="width:70px">CGST</th>
<th class="r" style="width:70px">SGST</th><th class="r" style="width:90px">Total</th>
</tr></thead>
<tbody>
<?php foreach($items as $i=>$item):?>
<tr><td class="r"><?=$i+1?></td>
<td><strong><?=htmlspecialchars($item['item_name'])?></strong>
<?php if(!empty($item['unit_symbol'])):?><br><span style="font-size:<?=$fs-3?>pt;color:#888"><?=htmlspecialchars($item['unit_symbol'])?></span><?php endif;?></td>
<?php if($template['show_hsn']):?><td class="r" style="font-size:9pt"><?=htmlspecialchars($item['hsn_code']??'')?></td><?php endif;?>
<td class="r"><?=number_format((float)$item['qty'],2)?></td>
<td class="r"><?=number_format((float)$item['rate'],2)?></td>
<td class="r"><?=number_format((float)$item['taxable_amount'],2)?></td>
<td class="r" style="font-size:9pt"><?=$item['cgst_rate']?>%<br><?=number_format((float)$item['cgst_amount'],2)?></td>
<td class="r" style="font-size:9pt"><?=$item['sgst_rate']?>%<br><?=number_format((float)$item['sgst_amount'],2)?></td>
<td class="r" style="font-weight:bold"><?=number_format((float)$item['total_amount'],2)?></td>
</tr>
<?php endforeach;?>
</tbody>
<tfoot><tr>
<td colspan="<?=$template['show_hsn']?6:5?>" class="r">Sub-total</td>
<td class="r"><?=number_format((float)$invoice['cgst_amount'],2)?></td>
<td class="r"><?=number_format((float)$invoice['sgst_amount'],2)?></td>
<td class="r"><?=number_format((float)$invoice['grand_total'],2)?></td>
</tr></tfoot>
</table>
<!-- Bottom section -->
<div class="bottom">
<div>
<?php if($template['show_tax_summary']):?>
<table class="tax-tbl" style="margin-bottom:10px">
<thead><tr><th>HSN/SAC</th><th>Taxable</th><th>CGST%</th><th>CGST</th><th>SGST%</th><th>SGST</th><th>Total</th></tr></thead>
<tbody>
<?php $hsnG=[];
foreach($items as $it){$k=($it['hsn_code']??'NA').'|'.$it['cgst_rate'];if(!isset($hsnG[$k])){$hsnG[$k]=['hsn'=>$it['hsn_code']??'—','taxable'=>0,'cr'=>$it['cgst_rate'],'ca'=>0,'sr'=>$it['sgst_rate'],'sa'=>0];}$hsnG[$k]['taxable']+=(float)$it['taxable_amount'];$hsnG[$k]['ca']+=(float)$it['cgst_amount'];$hsnG[$k]['sa']+=(float)$it['sgst_amount'];}
foreach($hsnG as $g):?>
<tr><td><?=$g['hsn']?></td><td><?=number_format($g['taxable'],2)?></td><td><?=$g['cr']?>%</td><td><?=number_format($g['ca'],2)?></td><td><?=$g['sr']?>%</td><td><?=number_format($g['sa'],2)?></td><td><?=number_format($g['ca']+$g['sa'],2)?></td></tr>
<?php endforeach;?>
</tbody></table>
<?php endif;?>
<?php if($template['show_bank_details']&&!empty($company['bank_account_no'])):?>
<div style="border:1px solid #e5e7eb;border-radius:6px;padding:8px 12px;font-size:<?=$fs-2?>pt;margin-bottom:10px">
<div style="font-weight:bold;color:<?=$p?>;margin-bottom:4px">Bank Details</div>
<div>Bank: <?=htmlspecialchars($company['bank_name']??'')?></div>
<div>A/C: <?=htmlspecialchars($company['bank_account_no']??'')?></div>
<div>IFSC: <?=htmlspecialchars($company['bank_ifsc']??'')?></div>
</div>
<?php endif;?>
<?php if($template['show_qr_code']):?>
<div style="display:flex;align-items:center;gap:8px">
<div style="width:60px;height:60px;border:2px solid <?=$p?>;border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:8pt;color:#999">QR</div>
<div style="font-size:<?=$fs-2?>pt;color:#555">Scan to pay via UPI<?php if(!empty($company['upi_id'])):?><br>UPI: <?=htmlspecialchars($company['upi_id'])?><?php endif;?></div>
</div>
<?php endif;?>
</div>
<div>
<div class="totals-box">
<div class="tot-row"><span>Taxable Amount</span><span><?=$sym?> <?=number_format((float)$invoice['taxable_amount'],2)?></span></div>
<div class="tot-row"><span>CGST</span><span><?=$sym?> <?=number_format((float)$invoice['cgst_amount'],2)?></span></div>
<div class="tot-row"><span>SGST</span><span><?=$sym?> <?=number_format((float)$invoice['sgst_amount'],2)?></span></div>
<div class="tot-row tot-grand" style="display:flex;justify-content:space-between;padding:10px 12px">
<span>GRAND TOTAL</span><span><?=$sym?> <?=number_format((float)$invoice['grand_total'],2)?></span></div>
</div>
<div class="words"><strong>Amount in words:</strong><br>
<?php $r=(int)floor($invoice['grand_total']);$p2=(int)round(($invoice['grand_total']-$r)*100);echo numWords($r).' Rupees'.($p2>0?' and '.numWords($p2).' Paise':'').' Only';?>
</div>
</div></div>
<?php if($template['show_terms']):?>
<div class="terms"><h6 style="font-weight:bold;margin-bottom:4px">Terms & Conditions:</h6>
<ol style="padding-left:16px;line-height:1.6">
<li>Payment due within 30 days of invoice date.</li>
<li>Interest @ 18% p.a. on overdue amounts.</li>
<li>Subject to local jurisdiction only.</li>
</ol></div>
<?php endif;?>
<?php if($template['show_signature']):?>
<div class="sig-row" style="margin-top:40px">
<div class="sig-box"><div style="height:40px"></div><div class="sig-line">Prepared By</div></div>
<div class="sig-box"><div style="height:40px"></div><div class="sig-line">Checked By</div></div>
<div class="sig-box"><div style="height:40px"></div><div class="sig-line">For <strong><?=htmlspecialchars($company['name']??'')?></strong><br>Authorised Signatory</div></div>
</div>
<?php endif;?>
<?=$template['footer_html']??''?>
<div style="text-align:center;margin-top:14px;font-size:<?=$fs-3?>pt;color:#aaa;border-top:1px solid #f0f0f0;padding-top:6px">
Computer generated document. | Generated by <?=APP_NAME?> v<?=APP_VERSION?>
</div>
</div></div>
</body></html>
