{{-- The letterhead footer, as on the invoice. --}}
<div class="foot">
    <div class="co">{{ $letter['footer_company'] }}</div>
    <div class="addr">{{ $letter['footer_address'] }}</div>
    <table><tr><td style="text-align:left">{{ $letter['footer_phone'] }}</td><td style="text-align:center">{{ $letter['footer_website'] }}</td><td style="text-align:right">{{ $letter['footer_email'] }}</td></tr></table>
    <div class="bar"></div>
</div>
