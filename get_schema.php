<?php

$addr = Illuminate\Support\Facades\Schema::getColumnListing('shipping_addresses');
$delv = Illuminate\Support\Facades\Schema::getColumnListing('delivery_methods');

echo "Shipping Addresses Table:\n";
print_r($addr);
echo "\nDelivery Methods Table:\n";
print_r($delv);
