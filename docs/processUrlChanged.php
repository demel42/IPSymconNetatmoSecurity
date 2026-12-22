<?php

declare(strict_types=1);

$scriptName = IPS_GetName($_IPS['SELF']) . '(' . $_IPS['SELF'] . ')';

$instID = $_IPS['InstanceID'];

// die neue URL, falls benötigt - nicht protokollieren, sie ermöglicht den Zugriff auf die Kamera
// $vpn_url = NetatmoSecurity_GetVpnUrl($instID);

// IPS_LogMessage($scriptName, 'vpn-url of instance ' . $instID . ' changed');

// hier den Code um eventuell notwendige Änderungen nachzuführen, z.B.

// ID's der HTML-Box-Variablen
$varIDs = [
    1234,
];

foreach ($varIDs as $varID) {
    SetValue($varID, GetValue($varID));
}
