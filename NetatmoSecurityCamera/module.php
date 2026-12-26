<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class NetatmoSecurityCamera extends IPSModuleStrict
{
    use NetatmoSecurity\StubsCommonLib;
    use NetatmoSecurityLocalLib;

    private static $api_server = 'api.netatmo.com';

    private static $image_fetch_timeout = 15; // Sekunden

    public static $MOTION_RELEASE = 60; // Sekunden
    public static $DOORBELL_RELEASE = 60; // Sekunden

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPropertyBoolean('log_no_parent', true);

        $this->RegisterPropertyString('product_type', '');
        $this->RegisterPropertyString('product_id', '');
        $this->RegisterPropertyString('home_id', '');

        $this->RegisterPropertyBoolean('with_last_contact', false);
        $this->RegisterPropertyBoolean('with_last_event', false);
        $this->RegisterPropertyBoolean('with_last_notification', false);
        $this->RegisterPropertyBoolean('with_wifi_strength', false);
        $this->RegisterPropertyBoolean('with_siren', false);
        $this->RegisterPropertyBoolean('with_local_detection', false);
        $this->RegisterPropertyBoolean('with_motion_detection', false);
        $this->RegisterPropertyBoolean('with_doorbell_detection', false);

        $this->RegisterPresentationProperty();

        $this->RegisterPropertyString('hook', '');
        $this->RegisterPropertyString('hook_key', '');

        $this->RegisterPropertyString('ipsIP', '');
        $this->RegisterPropertyInteger('ipsPort', 3777);
        $this->RegisterPropertyString('externalIP', '');
        $this->RegisterPropertyString('localCIDRs', '');
        $this->RegisterPropertyBoolean('prefer_local_url', true);

        $this->RegisterPropertyInteger('event_max_age', 14);
        $this->RegisterPropertyInteger('notification_max_age', 2);

        $this->RegisterPropertyString('ftp_path', '');
        $this->RegisterPropertyInteger('ftp_max_age', 14);

        $this->RegisterPropertyString('timelapse_path', '');
        $this->RegisterPropertyInteger('timelapse_hour', 0);
        $this->RegisterPropertyInteger('timelapse_max_age', 7);

        $this->RegisterPropertyString('images_path', 'netatmo-images');

        $this->RegisterPropertyInteger('new_event_script', 0);
        $this->RegisterPropertyInteger('notify_script', 0);
        $this->RegisterPropertyInteger('webhook_script', 0);
        $this->RegisterPropertyInteger('url_changed_script', 0);

        if (IPS_GetKernelVersion() < 7.0) {
            $this->RegisterPropertyInteger('ImportCategoryID', 0);
        }

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('CleanupPath', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "doCleanupPath", "");');
        $this->RegisterTimer('LoadTimelapse', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "doLoadTimelapse", "");');
        $this->RegisterTimer('MotionRelease', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "doMotionRelease", "");');
        $this->RegisterTimer('DoorbellRelease', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "doDoorbellRelease", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function GetCompatibleParents(): string
    {
        return '{"type": "connect", "moduleIDs": ["{DB1D3629-EF42-4E5E-92E3-696F3AAB0740}"]}';
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $this->CommonCleanupHook();
        }
        parent::Destroy();
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $product_type = $this->ReadPropertyString('product_type');
        if ($product_type == '') {
            $this->SendDebug(__FUNCTION__, '"product_type" is empty', 0);
            $r[] = $this->Translate('Product-Type must be specified');
        }

        $product_id = $this->ReadPropertyString('product_id');
        if ($product_id == '') {
            $this->SendDebug(__FUNCTION__, '"product_id" is empty', 0);
            $r[] = $this->Translate('Product-ID must be specified');
        }

        $home_id = $this->ReadPropertyString('home_id');
        if ($home_id == '') {
            $this->SendDebug(__FUNCTION__, '"home_id" is empty', 0);
            $r[] = $this->Translate('Home-ID must be specified');
        }

        $timelapse_path = $this->ReadPropertyString('timelapse_path');
        if ($timelapse_path != '') {
            $timelapse_hour = $this->ReadPropertyInteger('timelapse_hour');
            if ($timelapse_hour < -1 || $timelapse_hour > 23) {
                $this->SendDebug(__FUNCTION__, '"timelapse_hour" is invalid', 0);
                $r[] = $this->Translate('"hour of day" is invalid');
            }
        }

        $ipsIP = $this->ReadPropertyString('ipsIP');
        if ($ipsIP != '') {
            if ($this->determineIp($ipsIP) == false) {
                $this->SendDebug(__FUNCTION__, '"ipsIP" is invalid', 0);
                $r[] = $this->Translate('IP-Address is invalid');
            }
        }

        $externalIP = $this->ReadPropertyString('externalIP');
        if ($externalIP != '') {
            if ($this->determineIp($externalIP) == false) {
                $this->SendDebug(__FUNCTION__, '"externalIP" is invalid', 0);
                $r[] = $this->Translate('external IP-Address is invalid');
            }
        }

        $localCIDRs = $this->ReadPropertyString('localCIDRs');
        if ($localCIDRs != '') {
            $ok = true;
            $cidrs = explode(';', $localCIDRs);
            foreach ($cidrs as $cidr) {
                $p = explode('/', $cidr);
                if (count($p) != 2) {
                    $ok = false;
                    break;
                }
                $net = $p[0];
                $mask = $p[1];
                if (ip2long($net) == false) {
                    $ok = false;
                    break;
                }
                if (preg_match('/[0-9]{1,3}.[0-9]{1,3}.[0-9]{1,3}.[0-9]{1,3}/', $mask)) {
                    if (ip2long($mask) == false) {
                        $ok = false;
                        break;
                    }
                } else {
                    if (!is_numeric($mask) || $mask < 1 || $mask > 31) {
                        $ok = false;
                        break;
                    }
                }
            }
            if (!$ok) {
                $this->SendDebug(__FUNCTION__, '"localCIDRs" is invalid', 0);
                $r[] = $this->Translate('local CIDR\'s are invalid');
            }
        }

        $hook = $this->ReadPropertyString('hook');
        if ($hook != '' && $this->HookIsUsed($hook)) {
            $this->SendDebug(__FUNCTION__, '"hook" is already used', 0);
            $r[] = $this->Translate('Webhook is already in use');
        }

        return $r;
    }

    private function CheckModuleUpdate(array $oldInfo, array $newInfo): array
    {
        $r = [];

        if ($this->version2num($oldInfo) < $this->version2num('1.33')) {
            $path = 'webfront' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR;

            $ftp_path = $this->ReadPropertyString('ftp_path');
            if ($path == substr($ftp_path, 0, strlen($path))) {
                $r[] = $this->Translate('Property \'ftp_path\' will be adjusted');
            }

            $timelapse_path = $this->ReadPropertyString('timelapse_path');
            if ($path == substr($timelapse_path, 0, strlen($path))) {
                $r[] = $this->Translate('Property \'timelapse_path\' will be adjusted');
            }
        }

        if ($this->version2num($oldInfo) < $this->version2num('1.41')) {
            $r[] = $this->Translate('Set ident of media objects');
        }

        return $r;
    }

    private function CompleteModuleUpdate(array $oldInfo, array $newInfo): string
    {
        if ($this->version2num($oldInfo) < $this->version2num('1.33')) {
            $path = 'webfront' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR;

            $ftp_path = $this->ReadPropertyString('ftp_path');
            if ($path == substr($ftp_path, 0, strlen($path))) {
                $ftp_path = substr($ftp_path, strlen($path));
                IPS_SetProperty($this->InstanceID, 'ftp_path', $ftp_path);
            }

            $timelapse_path = $this->ReadPropertyString('timelapse_path');
            if ($path == substr($timelapse_path, 0, strlen($path))) {
                $timelapse_path = substr($timelapse_path, strlen($path));
                IPS_SetProperty($this->InstanceID, 'timelapse_path', $timelapse_path);
            }
        }

        if ($this->version2num($oldInfo) < $this->version2num('1.41')) {
            $m = [
                'Events'        => '.dat',
                'Notifications' => '.dat',
            ];

            foreach ($m as $ident => $extension) {
                $filename = 'media' . DIRECTORY_SEPARATOR . $this->InstanceID . '-' . $ident . $extension;
                @$mediaID = IPS_GetMediaIDByFile($filename);
                if ($mediaID != false) {
                    IPS_SetIdent($mediaID, $ident);
                }
            }
        }

        return '';
    }

    private function GetCapabilities(): array
    {
        $product_type = $this->ReadPropertyString('product_type');
        switch ($product_type) {
            case 'NACamera':
                $ret = [
                    'with_camera_status'      => true,
                    'with_light'              => false,
                    'with_power'              => true,
                    'with_siren'              => false,
                    'with_doorbell_detection' => false,
                    'with_motion_detection'   => $this->ReadPropertyBoolean('with_motion_detection'),
                ];
                break;
            case 'NOC':
                $ret = [
                    'with_camera_status'      => true,
                    'with_light'              => true,
                    'with_power'              => false,
                    'with_siren'              => $this->ReadPropertyBoolean('with_siren'),
                    'with_doorbell_detection' => false,
                    'with_motion_detection'   => $this->ReadPropertyBoolean('with_motion_detection'),
                ];
                break;
            case 'NDB':
                $ret = [
                    'with_camera_status'      => false,
                    'with_light'              => false,
                    'with_power'              => true,
                    'with_siren'              => false,
                    'with_doorbell_detection' => true,
                    'with_motion_detection'   => $this->ReadPropertyBoolean('with_motion_detection'),
                ];
                break;
            default:
                $ret = [
                    'with_camera_status'      => false,
                    'with_light'              => false,
                    'with_power'              => false,
                    'with_siren'              => false,
                    'with_doorbell_detection' => false,
                    'with_motion_detection'   => false,
                ];
                break;
        }

        return $ret;
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
        }

        $propertyNames = ['new_event_script', 'notify_script', 'url_changed_script', 'webhook_script'];
        if (IPS_GetKernelVersion() < 7.0) {
            $propertyNames[] = 'ImportCategoryID';
        }
        $this->MaintainReferences($propertyNames);

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('CleanupPath', 0);
            $this->MaintainTimer('LoadTimelapse', 0);
            $this->MaintainTimer('MotionRelease', 0);
            $this->MaintainTimer('DoorbellRelease', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('CleanupPath', 0);
            $this->MaintainTimer('LoadTimelapse', 0);
            $this->MaintainTimer('MotionRelease', 0);
            $this->MaintainTimer('DoorbellRelease', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('CleanupPath', 0);
            $this->MaintainTimer('LoadTimelapse', 0);
            $this->MaintainTimer('MotionRelease', 0);
            $this->MaintainTimer('DoorbellRelease', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $with_last_contact = $this->ReadPropertyBoolean('with_last_contact');
        $with_last_event = $this->ReadPropertyBoolean('with_last_event');
        $with_last_notification = $this->ReadPropertyBoolean('with_last_notification');
        $with_wifi_strength = $this->ReadPropertyBoolean('with_wifi_strength');
        $with_local_detection = $this->ReadPropertyBoolean('with_local_detection');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }

        $vpos = 1;

        $this->CommonMaintainVariable('Status', $this->Translate('State'), VARIABLETYPE_BOOLEAN, '~Alert.Reversed', $vpos++, true);
        $this->CommonMaintainVariable('LastContact', $this->Translate('Last communication'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $with_last_contact);
        $this->CommonMaintainVariable('LastEvent', $this->Translate('Last event'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $with_last_event);
        $this->CommonMaintainVariable('LastNotification', $this->Translate('Last notification'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, $with_last_notification);

        $this->CommonMaintainVariable('CameraStatus', $this->Translate('Camera state'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.CameraStatus', $vpos++, $with_camera_status);
        $this->CommonMaintainVariable('SDCardStatus', $this->Translate('SD-Card state'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.SDCardStatus', $vpos++, true);
        $this->CommonMaintainVariable('PowerStatus', $this->Translate('Power state'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.PowerStatus', $vpos++, $with_power);
        $this->CommonMaintainVariable('LightmodeStatus', $this->Translate('Lightmode state'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.LightModeStatus', $vpos++, $with_light);

        $this->CommonMaintainVariable('CameraAction', $this->Translate('Camera operation'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.CameraAction', $vpos++, $with_camera_status, true);
        $this->CommonMaintainVariable('LightAction', $this->Translate('Light operation'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.LightAction', $vpos++, $with_light, true);
        $this->CommonMaintainVariable('LightIntensity', $this->Translate('Light intensity'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.LightIntensity', $vpos++, $with_light, true);

        $this->CommonMaintainVariable('SirenStatus', $this->Translate('Siren state'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.SirenStatus', $vpos++, $with_siren);
        $this->CommonMaintainVariable('SirenAction', $this->Translate('Siren operation'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.SirenAction', $vpos++, $with_siren, true);

        if ($with_camera_status) {
            $this->MaintainAction('CameraAction', true);
        }
        if ($with_light) {
            $this->MaintainAction('LightAction', true);
            $this->MaintainAction('LightIntensity', true);
        }
        if ($with_siren) {
            $this->MaintainAction('SirenAction', true);
        }

        $this->CommonMaintainVariable('WifiStrength', $this->Translate('Strength of wifi-signal'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.WifiStrength', $vpos++, $with_wifi_strength);
        $this->CommonMaintainVariable('InLocalNetwork', $this->Translate('Connected to local network'), VARIABLETYPE_BOOLEAN, 'NetatmoSecurity.YesNo', $vpos++, $with_local_detection);

        $this->CommonMaintainVariable('MotionType', $this->Translate('Motion detected'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.MotionType', $vpos++, $with_motion_detection);

        $this->CommonMaintainVariable('Doorbell', $this->Translate('Call from doorbell'), VARIABLETYPE_INTEGER, 'NetatmoSecurity.Doorbell', $vpos++, $with_doorbell_detection);

        $vpos = 100;
        $this->MaintainMedia('Events', $this->Translate('Events'), MEDIATYPE_DOCUMENT, '.dat', false, $vpos++, true);
        $this->MaintainMedia('Notifications', $this->Translate('Notifications'), MEDIATYPE_DOCUMENT, '.dat', false, $vpos++, true);

        $product_id = $this->ReadPropertyString('product_id');
        $product_type = $this->ReadPropertyString('product_type');
        $product_info = $product_id . ' (' . $product_type . ')';
        $this->SetSummary($product_info);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('CleanupPath', 0);
            $this->MaintainTimer('LoadTimelapse', 0);
            $this->MaintainTimer('MotionRelease', 0);
            $this->MaintainTimer('DoorbellRelease', 0);
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        /*
        $dataFilter = '.*id[^:]*:["]*' . $product_id . '.*';
        $this->SendDebug(__FUNCTION__, 'set ReceiveDataFilter=' . $dataFilter, 0);
        $this->SetReceiveDataFilter($dataFilter);
         */

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $hook = $this->ReadPropertyString('hook');
            if ($hook != '') {
                $this->CommonRegisterHook($hook);
                $this->SendDebug(__FUNCTION__, 'webhook-url=' . $this->GetServerUrl() . $hook, 0);
                if ($this->GetServerUrl() != $this->GetLocalServerUrl()) {
                    $this->SendDebug(__FUNCTION__, 'webhook-url=' . $this->GetLocalServerUrl() . $hook, 0);
                }
            }
            $this->SetTimer();
        }

        $this->MaintainStatus(IS_ACTIVE);
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink(int $tstamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $hook = $this->ReadPropertyString('hook');
            if ($hook != '') {
                $this->CommonRegisterHook($hook);
                $this->SendDebug(__FUNCTION__, 'webhook-url=' . $this->GetServerUrl() . $hook, 0);
                if ($this->GetServerUrl() != $this->GetLocalServerUrl()) {
                    $this->SendDebug(__FUNCTION__, 'webhook-url=' . $this->GetLocalServerUrl() . $hook, 0);
                }
            }
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false) {
                $this->SetTimer();
            }
        }
    }

    // Millisekunden bis zum nächsten Auftreten der Uhrzeit hh:mm:ss (heute, wenn noch nicht vorbei, sonst morgen)
    private function msecUntilNextTime(int $hour, int $minute, int $second)
    {
        $now = time();
        $ts = mktime($hour, $minute, $second, (int) date('n', $now), (int) date('j', $now), (int) date('Y', $now));
        // Mindestabstand, damit ein knapp vor dem Zeitpunkt ausgelöster Timer nicht sofort erneut läuft
        if ($ts - $now < 60) {
            $ts = mktime($hour, $minute, $second, (int) date('n', $now), (int) date('j', $now) + 1, (int) date('Y', $now));
        }
        return ($ts - $now) * 1000;
    }

    private function SetTimer(): void
    {
        $this->SendDebug(__FUNCTION__, 'before: ' . $this->PrintTimer('LoadTimelapse'), 0);
        $timelapse_path = $this->ReadPropertyString('timelapse_path');
        $timelapse_hour = $this->ReadPropertyInteger('timelapse_hour');
        if ($timelapse_path != '' && $timelapse_hour >= 0 && $timelapse_hour < 24) {
            $msec = $this->msecUntilNextTime($timelapse_hour, 0, 1);
        } else {
            $msec = 0;
        }
        $this->MaintainTimer('LoadTimelapse', $msec);

        $this->SendDebug(__FUNCTION__, 'before: ' . $this->PrintTimer('CleanupPath'), 0);
        $msec = $this->msecUntilNextTime(0, 30, 0);
        $this->MaintainTimer('CleanupPath', $msec);
    }

    private function getConfiguratorValues(): array
    {
        $entries = [];

        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return $entries;
        }

        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            return $entries;
        }

        if (IPS_GetKernelVersion() < 7.0) {
            $catID = $this->ReadPropertyInteger('ImportCategoryID');
            $location = $this->GetConfiguratorLocation($catID);
        } else {
            $location = '';
        }

        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'GetLastData'];
        $data = $this->CommonSendDataToParent($SendData);
        $jdata = @json_decode((string) $data, true);

        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);

        $guid = '{7FAAE2B1-D5E8-4E51-9161-85F82EEE79DC}';
        $instIDs = (array) IPS_GetInstanceListByModuleID($guid);

        if (is_array($jdata)) {
            $home_id = $this->ReadPropertyString('home_id');
            $product_id = $this->ReadPropertyString('product_id');
            $homes = (array) $this->GetArrayElem($jdata, 'config.homes', []);
            foreach ($homes as $home) {
                $this->SendDebug(__FUNCTION__, 'home=' . $this->MaskDebug($home), 0);
                if (!isset($home['id'])) {
                    continue;
                }
                $home_id = $home['id'];
                $home_name = $this->GetArrayElem($home, 'name', 'ID:' . $home_id);
                if (isset($home['persons'])) {
                    $persons = $home['persons'];
                    if (is_array($persons)) {
                        foreach ($persons as $person) {
                            $this->SendDebug(__FUNCTION__, 'person=' . $this->MaskDebug($person), 0);

                            $person_id = $person['id'];
                            $pseudo = $this->GetArrayElem($person, 'pseudo', '');

                            $instanceID = 0;
                            foreach ($instIDs as $instID) {
                                if (@IPS_GetProperty($instID, 'person_id') == $person_id) {
                                    $this->SendDebug(__FUNCTION__, 'instance found: ' . IPS_GetName($instID) . ' (' . $instID . ')', 0);
                                    $instanceID = $instID;
                                    break;
                                }
                            }

                            if ($instanceID && IPS_GetInstance($instanceID)['ConnectionID'] != IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                                continue;
                            }

                            $entry = [
                                'instanceID' => $instanceID,
                                'name'       => $pseudo,
                                'home'       => $home_name,
                                'person_id'  => $person_id,
                                'create'     => [
                                    'moduleID'       => $guid,
                                    'location'       => $location,
                                    'info'           => $home_name . '\\' . $pseudo,
                                    'configuration'  => [
                                        'pseudo'     => $pseudo,
                                        'person_id'  => $person_id,
                                        'home_id'    => $home_id,
                                    ]
                                ]
                            ];
                            $entries[] = $entry;
                            $this->SendDebug(__FUNCTION__, 'instanceID=' . $instanceID . ', entry=' . $this->MaskDebug($entry), 0);
                        }
                    }
                }
            }
        }
        foreach ($instIDs as $instID) {
            $fnd = false;
            foreach ($entries as $entry) {
                if ($entry['instanceID'] == $instID) {
                    $fnd = true;
                    break;
                }
            }
            if ($fnd) {
                continue;
            }

            if (IPS_GetInstance($instID)['ConnectionID'] != IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                continue;
            }

            @$name = IPS_GetProperty($instID, 'pseudo');
            $home = '';
            @$person_id = IPS_GetProperty($instID, 'person_id');

            $entry = [
                'instanceID' => $instID,
                'name'       => $name,
                'home'       => $home,
                'person_id'  => $person_id,
            ];
            $entries[] = $entry;
            $this->SendDebug(__FUNCTION__, 'lost: instanceID=' . $instID . ', entry=' . $this->MaskDebug($entry), 0);
        }

        return $entries;
    }

    private function GetFormElements()
    {
        $product_type = $this->ReadPropertyString('product_type');
        switch ($product_type) {
            case 'NACamera':
                $product_type_s = 'Netatmo Indoor camera (Welcome)';
                break;
            case 'NOC':
                $product_type_s = 'Netatmo Outdoor camera (Presence)';
                break;
            case 'NDB':
                $product_type_s = 'Netatmo video doorbell';
                break;
            default:
                $product_type_s = 'Netatmo Camera';
                break;
        }
        $formElements = $this->GetCommonFormElements($product_type_s);

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $hook = $this->ReadPropertyString('hook');
        if ($this->GetStatus() == IS_ACTIVE && $hook != '') {
            $hint = $this->HookOwnerHint($hook);
            if ($hint != '') {
                $formElements[] = [
                    'type'    => 'Label',
                    'bold'    => true,
                    'caption' => $hint,
                ];
            }
        }

        $hook_unprotected = $this->ReadPropertyString('hook') != '' && $this->ReadPropertyString('hook_key') == '';
        if ($hook_unprotected) {
            $formElements[] = [
                'type'    => 'Label',
                'bold'    => true,
                'caption' => 'Attention: the webhook is not protected by an access key; live video, images and persons are accessible to anyone (e.g. via the Connect address)!'
            ];
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'ValidationTextBox',
                    'enabled' => false,
                    'name'    => 'product_type',
                    'caption' => 'Product-Type'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'enabled' => false,
                    'name'    => 'product_id',
                    'caption' => 'Product-ID'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'enabled' => false,
                    'name'    => 'home_id',
                    'caption' => 'Home-ID'
                ],
            ],
            'caption' => 'Basic configuration (don\'t change)',
        ];

        $items = [
            [
                'type'    => 'CheckBox',
                'name'    => 'with_last_contact',
                'caption' => 'last communication with Netatmo'
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'with_last_event',
                'caption' => 'last event from Netatmo'
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'with_last_notification',
                'caption' => 'last notification from Netatmo'
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'with_wifi_strength',
                'caption' => 'Strength of wifi-signal'
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'with_local_detection',
                'caption' => 'Detection whether the camera is connected to local network'
            ],
        ];

        if (in_array($product_type, ['NACamera', 'NOC', 'NDB'])) {
            $items[] = [
                'type'    => 'CheckBox',
                'name'    => 'with_motion_detection',
                'caption' => 'Motion detection'
            ];
        }

        if ($product_type == 'NDB') {
            $items[] = [
                'type'    => 'CheckBox',
                'name'    => 'with_doorbell_detection',
                'caption' => 'Doorbell detection'
            ];
        }

        if ($product_type == 'NOC') {
            $items[] = [
                'type'    => 'CheckBox',
                'name'    => 'with_siren',
                'caption' => 'Siren'
            ];
        }

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => $items,
            'caption' => 'optional data'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'     => 'ValidationTextBox',
                    'name'     => 'hook',
                    'validate' => $this->RegexpPattern('hook', true),
                    'caption'  => 'Webhook',
                ],
                $this->GetSecretFormItem('hook_key', 'Access key', ['width' => '350px']),
                [
                    'type'    => 'Button',
                    'caption' => 'Generate new access key',
                    'onClick' => 'IPS_RequestAction($id, "GenerateHookKey", "");',
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Calls from outside the local network (e.g. via the Connect address) need the parameter "key=<access key>"; URLs created by the module contain it automatically',
                ],
                [
                    'type'     => 'SelectScript',
                    'name'     => 'webhook_script',
                    'width'    => '600px',
                    'caption'  => 'Adjustment of the returned HTML code'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Access to the IPS server'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'ipsIP',
                    'caption' => 'IP-Address'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'ipsPort',
                    'caption' => 'Port-Number'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Check whether the retrieval is from the local network'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'externalIP',
                    'caption' => 'external IP-Address'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'localCIDRs',
                    'caption' => 'local CIDR\'s'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'prefer_local_url',
                    'caption' => 'Prefer local camera-url for video/images'
                ],
                [
                    'type'     => 'SelectScript',
                    'name'     => 'url_changed_script',
                    'width'    => '600px',
                    'caption'  => 'Call with changed VPN-URL'
                ],
            ],
            'caption'  => 'Webhook',
            'expanded' => $hook_unprotected,
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'images_path',
                    'caption' => 'Path for local copy of event images',
                ],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'event_max_age',
                    'caption' => 'Maximum age until deletion',
                    'minimum' => 0,
                    'suffix'  => 'days'
                ],
                [
                    'type'     => 'SelectScript',
                    'name'     => 'new_event_script',
                    'width'    => '600px',
                    'caption'  => 'Call upon receipt of new events'
                ],
            ],
            'caption' => 'Events'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'notification_max_age',
                    'caption' => 'Maximum age until deletion',
                    'minimum' => 0,
                    'suffix'  => 'days'
                ],
                [
                    'type'     => 'SelectScript',
                    'name'     => 'notify_script',
                    'width'    => '600px',
                    'caption'  => 'Call upon receipt of a notification'
                ],
            ],
            'caption' => 'Notifications'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'Label',
                    'caption' => 'Local copy of videos from Netatmo via FTP'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'ftp_path',
                    'caption' => 'Path'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'ftp_max_age',
                    'caption' => 'Maximum age until deletion',
                    'minimum' => 0,
                    'suffix'  => 'days'
                ],
            ],
            'caption' => 'FTP'
        ];

        if ($product_type == 'NOC') {
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => [
                    [
                        'type'    => 'Label',
                        'caption' => 'Local copy of Netatmo-Timelapse'
                    ],
                    [
                        'type'    => 'ValidationTextBox',
                        'name'    => 'timelapse_path',
                        'caption' => 'Path'
                    ],
                    [
                        'type'    => 'NumberSpinner',
                        'name'    => 'timelapse_hour',
                        'caption' => 'Startime',
                        'minimum' => 0,
                        'maximum' => 23,
                        'suffix'  => 'hour of day'
                    ],
                    [
                        'type'    => 'NumberSpinner',
                        'name'    => 'timelapse_max_age',
                        'caption' => 'maximum age until deletion',
                        'minimum' => 0,
                        'suffix'  => 'days'
                    ],
                ],
                'caption' => 'Timelapse'
            ];
        }

        if ($product_type == 'NACamera') {
            $entries = $this->getConfiguratorValues();
            $items = [];
            if (IPS_GetKernelVersion() < 7.0) {
                $items[] = [
                    'type'    => 'SelectCategory',
                    'name'    => 'ImportCategoryID',
                    'caption' => 'category for persons to be created'
                ];
            }
            $items[] = [
                'type'    => 'Configurator',
                'name'    => 'persons',
                'caption' => 'Persons',

                'rowCount' => $this->FormRowCount($entries),

                'add'    => false,
                'delete' => false,
                'sort'   => [
                    'column'    => 'name',
                    'direction' => 'ascending'
                ],
                'columns' => [
                    [
                        'caption' => 'Home',
                        'name'    => 'home',
                        'width'   => '200px'
                    ],
                    [
                        'caption' => 'Pseudonym',
                        'name'    => 'name',
                        'width'   => 'auto'
                    ],
                    [
                        'caption' => 'Id',
                        'name'    => 'person_id',
                        'width'   => '200px'
                    ]
                ],
                'values' => $entries,
            ];

            if (count($entries) > 0) {
                $formElements[] = [
                    'type'    => 'ExpansionPanel',
                    'items'   => $items,
                    'caption' => 'Persons'
                ];
            }
        }

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => [
                $this->GetInstallVarProfilesFormItem(),
                [
                    'type'     => 'List',
                    'columns'  => [
                        [
                            'name'     => 'type',
                            'width'    => '100px',
                            'caption'  => 'Type',
                        ],
                        [
                            'name'     => 'value',
                            'width'    => 'auto',
                            'caption'  => 'Value',
                        ],
                    ],
                    'add'      => false,
                    'delete'   => false,
                    'rowCount' => 2,
                    'values'   => [
                        [
                            'type'  => 'vpn_url',
                            'value' => $this->GetBuffer('vpn_url'),
                        ],
                        [
                            'type'  => 'local_url',
                            'value' => $this->GetBuffer('local_url'),
                        ],
                    ],
                    'caption'  => 'internal informations',
                ],
            ],
        ];

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Test area',
            'expanded'  => false,
            'items'     => [
                [
                    'type'    => 'TestCenter',
                ],
            ]
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    public function ReceiveData(string $data): string
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return '';
        }

        $jdata = $this->DataFlowDecode($data);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'invalid data => skip', 0);
            return '';
        }
        $this->SendDebug(__FUNCTION__, 'data=' . $this->MaskDebug($jdata), 0);

        $source = $jdata['Source'];
        $buf = $jdata['Buffer'];

        $home_id = $this->ReadPropertyString('home_id');
        $product_id = $this->ReadPropertyString('product_id');
        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }

        $with_wifi_strength = $this->ReadPropertyBoolean('with_wifi_strength');

        $event_max_age = $this->ReadPropertyInteger('event_max_age');
        $notification_max_age = $this->ReadPropertyInteger('notification_max_age');

        $now = time();
        $camera_ok = true;
        $sd_ok = true;
        $power_ok = true;

        $this->SendDebug(__FUNCTION__, 'source=' . $source, 0);

        if ($buf != '') {
            $jdata = json_decode($buf, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);

            switch ($source) {
                case 'QUERY':
                    $url_changed = false;
                    $n_new_events = 0;
                    $n_chg_events = 0;
                    $n_del_events = 0;

                    $module = [];
                    $states_homes = (array) $this->GetArrayElem($jdata, 'states.homes', []);
                    $this->SendDebug(__FUNCTION__, 'states_homes=' . $this->MaskDebug($states_homes), 0);
                    foreach ($states_homes as $states_home) {
                        // $this->SendDebug(__FUNCTION__, 'states_home=' . print_r($states_home, true), 0);
                        if (isset($states_home['id']) && $states_home['id'] != $home_id) {
                            continue;
                        }
                        $modules = (array) $this->GetArrayElem($states_home, 'modules', []);
                        // $this->SendDebug(__FUNCTION__, 'modules=' . print_r($modules, true), 0);
                        foreach ($modules as $m) {
                            if (isset($m['id']) && $m['id'] != $product_id) {
                                continue;
                            }
                            $module = $m;
                            $this->SendDebug(__FUNCTION__, 'decode module=' . $this->MaskDebug($module), 0);
                            break;
                        }
                        if ($module != []) {
                            break;
                        }
                    }

                    $events = [];
                    $events_homes = (array) $this->GetArrayElem($jdata, 'events.homes', []);
                    // $this->SendDebug(__FUNCTION__, 'events_homes=' . print_r($events_homes, true), 0);
                    foreach ($events_homes as $events_home) {
                        // $this->SendDebug(__FUNCTION__, 'events_home=' . print_r($events_home, true), 0);
                        if (isset($events_home['id']) && $events_home['id'] != $home_id) {
                            continue;
                        }
                        $events = (array) $this->GetArrayElem($events_home, 'events', []);
                        $this->SendDebug(__FUNCTION__, 'decode events=' . $this->MaskDebug($events), 0);
                        break;
                    }

                    if ($module != []) {
                        $vpn_url = $this->GetArrayElem($module, 'vpn_url', '');
                        if ($vpn_url != $this->GetBuffer('vpn_url')) {
                            $url_changed = true;
                            $this->SetBuffer('vpn_url', $vpn_url);
                            $this->SetBuffer('local_url', '');
                        }

                        $is_local = (bool) $this->GetArrayElem($module, 'is_local', true);
                        if ($is_local != $this->GetBuffer('is_local')) {
                            $url_changed = true;
                            $this->SetBuffer('is_local', $is_local ? '1' : '');
                            $this->SetBuffer('local_url', '');
                        }

                        if ($with_camera_status) {
                            $camera_status = $this->map_camera_status($this->GetArrayElem($module, 'monitoring', ''));
                            if (is_int($camera_status)) {
                                if ($camera_status != self::$CAMERA_STATUS_ON && $camera_status != self::$CAMERA_STATUS_OFF) {
                                    $camera_ok = false;
                                }
                                $this->SetValue('CameraStatus', $camera_status);
                                if ($camera_status == self::$CAMERA_STATUS_ON) {
                                    $v = self::$CAMERA_STATUS_OFF;
                                } else {
                                    $v = self::$CAMERA_STATUS_ON;
                                }
                                $this->SetValue('CameraAction', $v);
                            }
                        }

                        $sd_status = $this->map_sd_status($this->GetArrayElem($module, 'sd_status', ''));
                        if (is_int($sd_status)) {
                            if ($sd_status != self::$SDCARD_STATUS_READY) {
                                $sd_ok = false;
                            }
                            $this->SetValue('SDCardStatus', $sd_status);
                        }

                        if ($with_power) {
                            $power_status = $this->map_power_status($this->GetArrayElem($module, 'alim_status', ''));
                            if (is_int($power_status)) {
                                if ($power_status != self::$POWER_STATUS_GOOD) {
                                    $power_ok = false;
                                }
                                $this->SetValue('PowerStatus', $power_status);
                            }
                        }

                        if ($with_wifi_strength) {
                            $wifi_strength = $this->map_wifi_strength($this->GetArrayElem($module, 'wifi_strength', ''));
                            if (is_int($wifi_strength)) {
                                $this->SetValue('WifiStrength', $wifi_strength);
                            }
                        }

                        if ($with_light) {
                            $lightmode_status = $this->map_lightmode_status($this->GetArrayElem($module, 'floodlight', ''));
                            if (is_int($lightmode_status)) {
                                $this->SetValue('LightmodeStatus', $lightmode_status);
                                if ($lightmode_status == self::$LIGHT_STATUS_ON) {
                                    $v = self::$LIGHT_STATUS_OFF;
                                } else {
                                    $v = self::$LIGHT_STATUS_ON;
                                }
                                $this->SetValue('LightAction', $v);
                            }
                        }

                        if ($with_siren) {
                            $siren_status = $this->map_siren_status($this->GetArrayElem($module, 'siren_status', ''));
                            if (is_int($siren_status)) {
                                $this->SetValue('SirenStatus', $siren_status);
                                if ($siren_status == self::$SIREN_STATUS_ON) {
                                    $v = self::$SIREN_STATUS_OFF;
                                } else {
                                    $v = self::$SIREN_STATUS_ON;
                                }
                                $this->SetValue('SirenAction', $v);
                            }
                        }
                    }

                    $ref_ts = $now - ($event_max_age * 24 * 60 * 60);

                    $cur_events = [];
                    $new_events = [];
                    $s = $this->GetMediaContent('Events');
                    $prev_events = @json_decode((string) $s, true);
                    if (is_array($prev_events) == false) {
                        $prev_events = [];
                    }
                    $this->SendDebug(__FUNCTION__, 'prev_events=' . $this->MaskDebug($prev_events), 0);

                    if ($events != '') {
                        $this->SendDebug(__FUNCTION__, 'n_events=' . count($events), 0);
                        // $this->SendDebug(__FUNCTION__, 'decode events=' . print_r($events, true), 0);

                        foreach ($events as $event) {
                            // $this->SendDebug(__FUNCTION__, 'check event=' . print_r($event, true), 0);
                            if ($product_id != $event['module_id']) {
                                continue;
                            }
                            $this->SendDebug(__FUNCTION__, 'decode event=' . $this->MaskDebug($event), 0);

                            $event_id = $this->GetArrayElem($event, 'id', '');

                            if (isset($event['time'])) {
                                $tstamp = $event['time'];
                            } else {
                                $tstamp = $this->GetArrayElem($event, 'event_list.0.time', 0);
                            }

                            $new_event = [
                                'id'          => $event_id,
                                'tstamp'      => $tstamp,
                            ];

                            $video_id = $this->GetArrayElem($event, 'video_id', '');
                            if ($video_id != '') {
                                $new_event['video_id'] = $video_id;
                            }

                            $person_id = $this->GetArrayElem($event, 'person_id', '');
                            if ($person_id != '') {
                                $new_event['person_id'] = $person_id;
                            }

                            $message = $this->GetArrayElem($event, 'message', '');
                            if ($message != '') {
                                $new_event['message'] = $message;
                            }

                            $video_status = $this->GetArrayElem($event, 'video_status', '');
                            if ($video_status != '') {
                                $new_event['video_status'] = $video_status;
                            }

                            $is_arrival = $this->GetArrayElem($event, 'is_arrival', '');
                            if ($is_arrival != '') {
                                $new_event['is_arrival'] = $is_arrival;
                            }

                            $type = $this->GetArrayElem($event, 'type', '');
                            if ($type == 'sd') {
                                $sub_type = $this->GetArrayElem($event, 'sub_type', '');
                                $type = ($sub_type == 4) ? 'sd_ok' : 'sd_nok';
                            }
                            if ($type == 'siren_sounding') {
                                $sub_type = $this->GetArrayElem($event, 'sub_type', '');
                                $type = ($sub_type == 1) ? 'siren_sounding' : 'siren_stopped';
                            }
                            if ($type != '') {
                                $new_event['event_type'] = $type;
                            }

                            $module_id = $this->GetArrayElem($event, 'module_id', '');
                            if ($module_id != '') {
                                $new_event['module_id'] = $module_id;
                            }

                            $snapshot = [];
                            $snapshot_id = $this->GetArrayElem($event, 'snapshot.id', '');
                            $snapshot_key = $this->GetArrayElem($event, 'snapshot.key', '');
                            if ($snapshot_id != '' && $snapshot_key != '') {
                                $snapshot['id'] = $snapshot_id;
                                $snapshot['key'] = $snapshot_key;
                            }
                            $snapshot_filename = $this->GetArrayElem($event, 'snapshot.filename', '');
                            if ($snapshot_filename != '') {
                                $snapshot['filename'] = $snapshot_filename;
                            }
                            $snapshot_url = $this->GetArrayElem($event, 'snapshot.url', '');
                            if ($snapshot_url == '' && $snapshot_filename != '') {
                                $snapshot_url = $this->GetPictureUrl4Filename($snapshot_filename, true);
                            }
                            if ($snapshot_url != '') {
                                $snapshot_cache = 'snapshot-' . $event_id;
                                $this->SaveImage2Cache($snapshot_cache, $snapshot_url, $tstamp);
                                $snapshot['cache'] = $snapshot_cache;
                            }
                            if ($snapshot != []) {
                                $new_event['snapshot'] = $snapshot;
                            }

                            $vignette = [];
                            $vignette_id = $this->GetArrayElem($event, 'vignette.id', '');
                            $vignette_key = $this->GetArrayElem($event, 'vignette.key', '');
                            if ($vignette_id != '' && $vignette_key != '') {
                                $vignette['id'] = $vignette_id;
                                $vignette['key'] = $vignette_key;
                            }
                            $vignette_filename = $this->GetArrayElem($event, 'vignette.filename', '');
                            if ($vignette_filename != '') {
                                $vignette['filename'] = $vignette_filename;
                            }
                            $vignette_url = $this->GetArrayElem($event, 'vignette.url', '');
                            if ($vignette_url == '' && $vignette_filename != '') {
                                $vignette_url = $this->GetPictureUrl4Filename($vignette_filename, true);
                            }
                            if ($vignette_url != '') {
                                $vignette_cache = 'vignette-' . $event_id;
                                $this->SaveImage2Cache($vignette_cache, $vignette_url, $tstamp);
                                $vignette['cache'] = $vignette_cache;
                            }
                            if ($vignette != []) {
                                $new_event['vignette'] = $vignette;
                            }

                            $new_subevents = [];
                            $subevents = $this->GetArrayElem($event, 'subevents', '');
                            if ($subevents != '') {
                                foreach ($subevents as $subevent) {
                                    $this->SendDebug(__FUNCTION__, 'decode subevent=' . $this->MaskDebug($subevent), 0);
                                    $subevent_id = $this->GetArrayElem($subevent, 'id', '');
                                    $type = $this->GetArrayElem($subevent, 'type', '');
                                    $ts = $this->GetArrayElem($subevent, 'time', 0);
                                    $message = $this->GetArrayElem($subevent, 'message', '');

                                    $new_subevent = [
                                        'id'         => $subevent_id,
                                        'tstamp'     => $ts,
                                        'event_type' => $type,
                                        'message'    => $message,
                                    ];

                                    $snapshot = [];
                                    $snapshot_id = $this->GetArrayElem($subevent, 'snapshot.id', '');
                                    $snapshot_key = $this->GetArrayElem($subevent, 'snapshot.key', '');
                                    if ($snapshot_id != '' && $snapshot_key != '') {
                                        $snapshot['id'] = $snapshot_id;
                                        $snapshot['key'] = $snapshot_key;
                                    }
                                    $snapshot_filename = $this->GetArrayElem($subevent, 'snapshot.filename', '');
                                    if ($snapshot_filename != '') {
                                        $snapshot['filename'] = $snapshot_filename;
                                    }
                                    $snapshot_url = $this->GetArrayElem($subevent, 'snapshot.url', '');
                                    if ($snapshot_url == '' && $snapshot_filename != '') {
                                        $snapshot_url = $this->GetPictureUrl4Filename($snapshot_filename, true);
                                    }
                                    if ($snapshot_url != '') {
                                        $snapshot_cache = 'snapshot-' . $subevent_id;
                                        $this->SaveImage2Cache($snapshot_cache, $snapshot_url, $tstamp);
                                        $snapshot['cache'] = $snapshot_cache;
                                    }
                                    if ($snapshot != []) {
                                        $new_subevent['snapshot'] = $snapshot;
                                    }

                                    $vignette = [];
                                    $vignette_id = $this->GetArrayElem($subevent, 'vignette.id', '');
                                    $vignette_key = $this->GetArrayElem($subevent, 'vignette.key', '');
                                    if ($vignette_id != '' && $vignette_key != '') {
                                        $vignette['id'] = $vignette_id;
                                        $vignette['key'] = $vignette_key;
                                    }
                                    $vignette_filename = $this->GetArrayElem($subevent, 'vignette.filename', '');
                                    if ($vignette_filename != '') {
                                        $vignette['filename'] = $vignette_filename;
                                    }
                                    $vignette_url = $this->GetArrayElem($subevent, 'vignette.url', '');
                                    if ($vignette_url == '' && $vignette_filename != '') {
                                        $vignette_url = $this->GetPictureUrl4Filename($vignette_filename, true);
                                    }
                                    if ($vignette_url != '') {
                                        $vignette_cache = 'vignette-' . $subevent_id;
                                        $this->SaveImage2Cache($vignette_cache, $vignette_url, $tstamp);
                                        $vignette['cache'] = $vignette_cache;
                                    }
                                    if ($vignette != []) {
                                        $new_subevent['vignette'] = $vignette;
                                    }

                                    $new_subevents[] = $new_subevent;
                                }
                                $new_event['subevents'] = $new_subevents;
                            }

                            // $this->SendDebug(__FUNCTION__, 'new_event=' . print_r($new_event, true), 0);
                            $cur_events[] = $new_event;

                            $fnd = false;
                            if ($prev_events != '') {
                                foreach ($prev_events as $prev_event) {
                                    if ($prev_event['id'] == $new_event['id']) {
                                        $fnd = true;
                                        break;
                                    }
                                }
                            }
                            if ($fnd == false) {
                                $new_events[] = $new_event;
                            }
                        }
                    }

                    $n_new_events = count($new_events);
                    $first_new_ts = false;
                    if ($cur_events != []) {
                        usort($cur_events, ['NetatmoSecurityCamera', 'cmp_events']);
                        $first_new_ts = $cur_events[0]['tstamp'];
                        $this->SendDebug(__FUNCTION__, 'found events: new=' . $n_new_events . ', total=' . count($cur_events) . ', first=' . date('d.m.Y H:i:s', $first_new_ts), 0);
                    }
                    $n_chg_events = 0;
                    $n_del_events = 0;
                    if ($prev_events != '') {
                        foreach ($prev_events as $prev_event) {
                            if ($prev_event['tstamp'] < $ref_ts) {
                                $n_del_events++;
                                $this->SendDebug(__FUNCTION__, 'delete id=' . $prev_event['id'] . ', ts=' . date('d.m.Y H:i:s', $prev_event['tstamp']), 0);
                                continue;
                            }
                            $fnd = false;
                            if ($cur_events != []) {
                                foreach ($cur_events as $new_event) {
                                    if ($new_event['id'] == $prev_event['id']) {
                                        $fnd = true;
                                        if (json_encode($new_event) != json_encode($prev_event)) {
                                            $n_chg_events++;
                                        }
                                        break;
                                    }
                                }
                            }
                            if ($fnd) {
                                continue;
                            }
                            if ($first_new_ts && $prev_event['tstamp'] > $first_new_ts && !isset($prev_event['deleted'])) {
                                $this->SendDebug(__FUNCTION__, 'mark as deleted: id=' . $prev_event['id'] . ', ts=' . date('d.m.Y H:i:s', $prev_event['tstamp']), 0);
                                $prev_event['deleted'] = true;
                                $n_chg_events++;
                            }
                            $cur_events[] = $prev_event;
                        }
                        $this->SendDebug(__FUNCTION__, 'cleanup events: changed=' . $n_chg_events . ', deleted=' . $n_del_events, 0);
                    }

                    if ($cur_events != []) {
                        usort($cur_events, ['NetatmoSecurityCamera', 'cmp_events']);
                        $s = json_encode($cur_events);
                    } else {
                        $s = '';
                    }
                    $this->SetMediaContent('Events', $s);

                    $n = 0;
                    $i = 0;
                    $files = $this->GetImageCacheList();
                    if (is_array($files)) {
                        $n = count($files);
                        foreach ($files as $file) {
                            $i += $file['size'];
                        }
                    }
                    $this->SendDebug(__FUNCTION__, $n . ' cached images with total size of ' . (int) ($i / (1024 * 1024)) . ' MB', 0);

                    $with_last_event = $this->ReadPropertyBoolean('with_last_event');
                    if ($with_last_event && $n_new_events > 0) {
                        $this->SetValue('LastEvent', $now);
                    }

                    $system_ok = $this->GetArrayElem($jdata, 'status', '') == 'ok' ? true : false;
                    $status = $system_ok && $camera_ok && $sd_ok && $power_ok;
                    $this->SendDebug(__FUNCTION__, 'states: system=' . $this->bool2str($system_ok) . ', camera=' . $this->bool2str($camera_ok) . ', sd=' . $this->bool2str($sd_ok) . ', power=' . $this->bool2str($power_ok) . ' => ' . $this->bool2str($status), 0);
                    $this->SetValue('Status', $status);

                    $with_last_contact = $this->ReadPropertyBoolean('with_last_contact');
                    if ($with_last_contact) {
                        $tstamp = $this->GetArrayElem($jdata, 'time_server', 0);
                        $this->SetValue('LastContact', $tstamp);
                    }

                    if ($n_new_events > 0 || $n_chg_events > 0 || $n_del_events > 0) {
                        $new_event_script = $this->ReadPropertyInteger('new_event_script');
                        if (IPS_ScriptExists($new_event_script)) {
                            $opts = [
                                'InstanceID'  => $this->InstanceID,
                                'new_events'  => json_encode($new_events)
                            ];
                            $r = IPS_RunScriptWaitEx($new_event_script, $opts);
                            $this->SendDebug(__FUNCTION__, 'new_event_script=' . IPS_GetName($new_event_script) . ', ret=' . $r, 0);
                        }
                    }

                    if ($url_changed) {
                        $url_changed_script = $this->ReadPropertyInteger('url_changed_script');
                        if (IPS_ScriptExists($url_changed_script)) {
                            $r = IPS_RunScriptWaitEx($url_changed_script, ['InstanceID' => $this->InstanceID]);
                            $this->SendDebug(__FUNCTION__, 'url_changed_script=' . IPS_GetName($url_changed_script) . ', ret=' . $r, 0);
                        }
                    }

                    if ($with_light) {
                        $this->GetLightConfig();
                    }

                    $homes = $this->GetArrayElem($jdata, 'config.homes', '');
                    if ($homes != '') {
                        foreach ($homes as $home) {
                            if (isset($home['id']) && $home['id'] != $home_id) {
                                continue;
                            }
                            $persons = $this->GetArrayElem($home, 'persons', '');
                            if ($persons != '') {
                                foreach ($persons as $person) {
                                    $this->SendDebug(__FUNCTION__, 'decode person=' . $this->MaskDebug($person), 0);
                                    $person_id = $this->GetArrayElem($person, 'id', '');
                                    $person_url = $this->GetArrayElem($person, 'url', '');
                                    if ($person_url != false) {
                                        $this->SaveImage2Cache('person-' . $person_id, $person_url);
                                    }
                                }
                            }
                        }
                    }
                    break;
                case 'PUSH':
                    $ref_ts = $now - ($notification_max_age * 24 * 60 * 60);
                    $notification = $jdata;

                    if (isset($notification['extra_params'])) {
                        $this->SendDebug(__FUNCTION__, 'notification with "extra_params" ignored', 0);
                        break;
                    }

                    $new_notifications = [];
                    $cur_notifications = [];
                    $s = $this->GetMediaContent('Notifications');
                    $prev_notifications = @json_decode((string) $s, true);
                    if (is_array($prev_notifications) == false) {
                        $prev_notifications = [];
                    }
                    foreach ($prev_notifications as $prev_notification) {
                        if ($prev_notification['tstamp'] < $ref_ts) {
                            continue;
                        }
                        $cur_notifications[] = $prev_notification;
                    }

                    $camera_id = $this->GetArrayElem($notification, 'camera_id', '');
                    if ($camera_id == '' || $product_id == $camera_id) {
                        $this->SendDebug(__FUNCTION__, 'decode notification=' . $this->MaskDebug($notification), 0);

                        $push_type = $this->GetArrayElem($notification, 'push_type', '');

                        $event_id = $this->GetArrayElem($notification, 'event_id', '');
                        $event_type = $this->GetArrayElem($notification, 'event_type', '');
                        $sub_type = $this->GetArrayElem($notification, 'sub_type', '');
                        $message = $this->GetArrayElem($notification, 'message', '');

                        switch ($push_type) {
                            case 'NOC-movement':
                            case 'NOC-human':
                            case 'NOC-animal':
                            case 'NOC-vehicle':
                            case 'NDB-human':
                                switch ($push_type) {
                                    case 'NOC-movement':
                                        $message = $this->Translate('Movement detected');
                                        $motion_type = self::$MOTION_TYPE_MOVEMENT;
                                        break;
                                    case 'NOC-human':
                                    case 'NDB-human':
                                        $message = $this->Translate('Person captured');
                                        $motion_type = self::$MOTION_TYPE_HUMAN;
                                        break;
                                    case 'NOC-animal':
                                        $message = $this->Translate('Animal captured');
                                        $motion_type = self::$MOTION_TYPE_ANIMAL;
                                        break;
                                    case 'NOC-vehicle':
                                        $message = $this->Translate('Vehicle captured');
                                        $motion_type = self::$MOTION_TYPE_VEHICLE;
                                        break;
                                    default:
                                        if ($message == '') {
                                            $message = $event_type . '-' . $sub_type;
                                        }
                                        $motion_type = self::$MOTION_TYPE_NONE;
                                        break;
                                }
                                if ($with_motion_detection && $motion_type != self::$MOTION_TYPE_NONE) {
                                    $this->SetValue('MotionType', $motion_type);
                                    $this->MaintainTimer('MotionRelease', self::$MOTION_RELEASE * 1000);
                                }

                                $cur_notification = [
                                    'tstamp'       => $now,
                                    'id'           => $event_id,
                                    'push_type'    => $push_type,
                                    'event_type'   => $event_type,
                                    'message'      => $message,
                                ];

                                $subevent_id = $this->GetArrayElem($notification, 'subevent_id', '');
                                if ($subevent_id != '') {
                                    $cur_notification['subevent_id'] = $subevent_id;
                                }

                                $snapshot = [];
                                $snapshot_id = $this->GetArrayElem($notification, 'snapshot_id', '');
                                $snapshot_key = $this->GetArrayElem($notification, 'snapshot_key', '');
                                if ($snapshot_id != '' && $snapshot_key != '') {
                                    $snapshot['id'] = $snapshot_id;
                                    $snapshot['key'] = $snapshot_key;
                                }
                                $snapshot_url = $this->GetArrayElem($notification, 'snapshot_url', '');
                                if ($snapshot_url != '') {
                                    $snapshot_cache = 'snapshot-' . $subevent_id;
                                    $this->SaveImage2Cache($snapshot_cache, $snapshot_url, $now);
                                    $snapshot['cache'] = $snapshot_cache;
                                }
                                if ($snapshot != []) {
                                    $cur_notification['snapshot'] = $snapshot;
                                }

                                $vignette = [];
                                $vignette_id = $this->GetArrayElem($notification, 'vignette_id', '');
                                $vignette_key = $this->GetArrayElem($notification, 'vignette_key', '');
                                if ($vignette_id != '' && $vignette_key != '') {
                                    $vignette['id'] = $vignette_id;
                                    $vignette['key'] = $vignette_key;
                                }
                                $vignette_url = $this->GetArrayElem($notification, 'vignette_url', '');
                                if ($vignette_url != '') {
                                    $vignette_cache = 'vignette-' . $subevent_id;
                                    $this->SaveImage2Cache($vignette_cache, $vignette_url, $now);
                                    $vignette['cache'] = $vignette_cache;
                                }
                                if ($vignette != []) {
                                    $cur_notification['vignette'] = $vignette;
                                }

                                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ', event_type=' . $event_type . ', sub_type=' . $sub_type . ' => ' . $this->MaskDebug($cur_notification), 0);

                                $cur_notifications[] = $cur_notification;
                                $new_notifications[] = $cur_notification;
                                break;
                            case 'NACamera-movement':
                            case 'NACamera-person':
                            case 'NACamera-human':
                            case 'NACamera-animal':
                                switch ($push_type) {
                                    case 'NACamera-movement':
                                        $message = $this->Translate('Movement detected');
                                        $motion_type = self::$MOTION_TYPE_MOVEMENT;
                                        break;
                                    case 'NACamera-person':
                                    case 'NACamera-human':
                                        $message = $this->Translate('Person captured');
                                        $is_known = false;
                                        if (isset($notification['persons'])) {
                                            foreach ($notification['persons'] as $person) {
                                                $is_known = (bool) $this->GetArrayElem($person, 'is_known', false);
                                                if ($is_known) {
                                                    break;
                                                }
                                            }
                                        }
                                        $motion_type = $is_known ? self::$MOTION_TYPE_PERSON : self::$MOTION_TYPE_HUMAN;
                                        break;
                                    case 'NACamera-animal':
                                        $message = $this->Translate('Animal captured');
                                        $motion_type = self::$MOTION_TYPE_ANIMAL;
                                        break;
                                    default:
                                        if ($message == '') {
                                            $message = $event_type . '-' . $sub_type;
                                        }
                                        $motion_type = self::$MOTION_TYPE_NONE;
                                        break;
                                }
                                if ($with_motion_detection && $motion_type != self::$MOTION_TYPE_NONE) {
                                    $this->SetValue('MotionType', $motion_type);
                                    $this->MaintainTimer('MotionRelease', self::$MOTION_RELEASE * 1000);
                                }

                                $cur_notification = [
                                    'tstamp'       => $now,
                                    'id'           => $event_id,
                                    'push_type'    => $push_type,
                                    'event_type'   => $event_type,
                                    'message'      => $message,
                                ];

                                $snapshot = [];
                                $snapshot_id = $this->GetArrayElem($notification, 'snapshot_id', '');
                                $snapshot_key = $this->GetArrayElem($notification, 'snapshot_key', '');
                                if ($snapshot_id != '' && $snapshot_key != '') {
                                    $snapshot['id'] = $snapshot_id;
                                    $snapshot['key'] = $snapshot_key;
                                }
                                $snapshot_url = $this->GetArrayElem($notification, 'snapshot_url', '');
                                if ($snapshot_url != '') {
                                    $snapshot_cache = 'snapshot-' . $event_id;
                                    $this->SaveImage2Cache($snapshot_cache, $snapshot_url, $now);
                                    $snapshot['cache'] = $snapshot_cache;
                                }
                                if ($snapshot != []) {
                                    $cur_notification['snapshot'] = $snapshot;
                                }

                                $vignette = [];
                                $vignette_id = $this->GetArrayElem($notification, 'vignette_id', '');
                                $vignette_key = $this->GetArrayElem($notification, 'vignette_key', '');
                                if ($vignette_id != '' && $vignette_key != '') {
                                    $vignette['id'] = $vignette_id;
                                    $vignette['key'] = $vignette_key;
                                }
                                $vignette_url = $this->GetArrayElem($notification, 'vignette.url', '');
                                if ($vignette_url != '') {
                                    $vignette_cache = 'vignette-' . $event_id;
                                    $this->SaveImage2Cache($vignette_cache, $vignette_url, $now);
                                    $vignette['cache'] = $vignette_cache;
                                }
                                if ($vignette != []) {
                                    $cur_notification['vignette'] = $vignette;
                                }

                                if (isset($notification['persons'])) {
                                    $cur_persons = [];
                                    $persons = $notification['persons'];
                                    foreach ($persons as $person) {
                                        $this->SendDebug(__FUNCTION__, 'decode person=' . $this->MaskDebug($person), 0);

                                        $person_id = $this->GetArrayElem($person, 'id', '');
                                        $cur_person = [
                                            'person_id' => $person_id,
                                        ];

                                        $is_known = $this->GetArrayElem($person, 'is_known', '');
                                        if ($is_known != '') {
                                            $cur_person['is_known'] = $is_known;
                                        }

                                        $face_id = $this->GetArrayElem($person, 'face_id', $person_id);
                                        $face_key = $this->GetArrayElem($person, 'face_key', '');
                                        if ($face_id != '' && $face_key != '') {
                                            $cur_person['face_id'] = $face_id;
                                            $cur_person['face_key'] = $face_key;
                                        }
                                        $face_url = $this->GetArrayElem($person, 'face_url', '');
                                        if ($face_url != '') {
                                            $face_cache = 'face-' . $face_id;
                                            $this->SaveImage2Cache($face_cache, $face_url, $now);
                                            $cur_person['face_cache'] = $face_cache;
                                        }

                                        $cur_persons[] = $cur_person;
                                    }
                                    if ($cur_persons != []) {
                                        $cur_notification['persons'] = $cur_persons;
                                    }
                                }

                                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ', event_type=' . $event_type . ', sub_type=' . $sub_type . ' => ' . $this->MaskDebug($cur_notification), 0);

                                $cur_notifications[] = $cur_notification;
                                $new_notifications[] = $cur_notification;
                                break;
                            case 'NACamera-tag_big_move':
                            case 'NACamera-tag_small_move':
                                $cur_notification = [
                                    'tstamp'       => $now,
                                    'id'           => $event_id,
                                    'push_type'    => $push_type,
                                    'event_type'   => $event_type,
                                    'message'      => $message,
                                ];

                                $module_id = $this->GetArrayElem($notification, 'module_id', '');
                                if ($module_id != '') {
                                    $cur_notification['module_id'] = $module_id;
                                }

                                $snapshot = [];
                                $snapshot_id = $this->GetArrayElem($notification, 'snapshot_id', '');
                                $snapshot_key = $this->GetArrayElem($notification, 'snapshot_key', '');
                                if ($snapshot_id != '' && $snapshot_key != '') {
                                    $snapshot['id'] = $snapshot_id;
                                    $snapshot['key'] = $snapshot_key;
                                }
                                $snapshot_url = $this->GetArrayElem($notification, 'snapshot_url', '');
                                if ($snapshot_url != '') {
                                    $snapshot_cache = 'snapshot-' . $event_id;
                                    $this->SaveImage2Cache($snapshot_cache, $snapshot_url, $now);
                                    $snapshot['cache'] = $snapshot_cache;
                                }
                                if ($snapshot != []) {
                                    $cur_notification['snapshot'] = $snapshot;
                                }

                                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ', event_type=' . $event_type . ' => ' . $this->MaskDebug($cur_notification), 0);

                                $cur_notifications[] = $cur_notification;
                                $new_notifications[] = $cur_notification;
                                break;
                            case 'connection':
                            case 'disconnection':
                            case 'NACamera-connection':
                            case 'NACamera-disconnection':
                            case 'NOC-connection':
                            case 'NOC-disconnection':
                            case 'NDB-connection':
                            case 'NDB-disconnection':
                            case 'off':
                            case 'on':
                            case 'NACamera-off':
                            case 'NACamera-on':
                            case 'NOC-off':
                            case 'NOC-on':
                            case 'NOC-light_mode':
                            case 'NOC-ftp':
                            case 'NACamera-alarm_started':
                            case 'NDB-incoming_call':
                            case 'NDB-accepted_call':
                            case 'NDB-missed_call':
                                $camera_status = self::$CAMERA_STATUS_UNDEFINED;
                                $lightmode_status = self::$LIGHT_STATUS_UNDEFINED;
                                $doorbell_type = self::$DOORBELL_TYPE_NONE;
                                switch ($push_type) {
                                    case 'connection':
                                    case 'NACamera-connection':
                                    case 'NOC-connection':
                                    case 'NDB-connection':
                                        $message = $this->Translate('Camera connected');
                                        break;
                                    case 'disconnection':
                                    case 'NACamera-disconnection':
                                    case 'NOC-disconnection':
                                    case 'NDB-disconnection':
                                        $message = $this->Translate('Camera disconnected');
                                        $camera_status = self::$CAMERA_STATUS_DISCONNECTED;
                                        break;
                                    case 'off':
                                    case 'NACamera-off':
                                    case 'NOC-off':
                                        $message = $this->Translate('Monitoring disabled');
                                        $camera_status = self::$CAMERA_STATUS_OFF;
                                        break;
                                    case 'on':
                                    case 'NACamera-on':
                                    case 'NOC-on':
                                        $message = $this->Translate('Monitoring enabled');
                                        $camera_status = self::$CAMERA_STATUS_ON;
                                        break;
                                    case 'light_mode':
                                    case 'NOC-light_mode':
                                        if ($sub_type != '') {
                                            $message = $this->Translate('Light-mode changed to ' . $sub_type);
                                            $lightmode_status = $this->map_lightmode_status($sub_type);
                                        } else {
                                            $message = $this->Translate('Light-mode changed' . $sub_type);
                                        }
                                        break;
                                    case 'NOC-ftp':
                                        switch ($message) {
                                            case 'ftp-0':
                                                $message = $this->Translate('Upload successful (FTP)');
                                                $event_type = 'ftp-ok';
                                                break;
                                            case 'ftp-3':
                                                $message = $this->Translate('Network error (FTP)');
                                                $event_type = 'ftp-nok';
                                                break;
                                            default:
                                                $event_type = 'ftp-nok';
                                                break;
                                        }
                                        break;
                                    case 'NACamera-alarm_started':
                                        $message = $this->Translate('Alarm triggered');
                                        break;
                                    case 'NDB-incoming_call':
                                        $message = $this->Translate('Incoming call');
                                        $doorbell_type = self::$DOORBELL_TYPE_INCOMING;
                                        break;
                                    case 'NDB-accepted_call':
                                        $message = $this->Translate('Accepted call');
                                        $doorbell_type = self::$DOORBELL_TYPE_ACCEPTED;
                                        break;
                                    case 'NDB-missed_call':
                                        $message = $this->Translate('Missed call');
                                        $doorbell_type = self::$DOORBELL_TYPE_MISSED;
                                        break;
                                    default:
                                        if ($message == '') {
                                            $message = $event_type . '-' . $sub_type;
                                        }
                                        break;
                                }

                                if ($with_camera_status && $camera_status != self::$CAMERA_STATUS_UNDEFINED) {
                                    $this->SetValue('CameraStatus', $camera_status);
                                    if ($camera_status == self::$CAMERA_STATUS_ON) {
                                        $v = self::$CAMERA_STATUS_OFF;
                                    } else {
                                        $v = self::$CAMERA_STATUS_ON;
                                    }
                                    $this->SetValue('CameraAction', $v);
                                    $this->SendDebug(__FUNCTION__, 'camera_status=' . $camera_status, 0);
                                }

                                if ($with_light && $lightmode_status != self::$LIGHT_STATUS_UNDEFINED) {
                                    $this->SetValue('LightmodeStatus', $lightmode_status);
                                    if ($lightmode_status == self::$LIGHT_STATUS_ON) {
                                        $v = self::$LIGHT_STATUS_OFF;
                                    } else {
                                        $v = self::$LIGHT_STATUS_ON;
                                    }
                                    $this->SetValue('LightAction', $v);
                                    $this->SendDebug(__FUNCTION__, 'lightmode_status=' . $lightmode_status, 0);
                                }

                                if ($with_doorbell_detection && $doorbell_type != self::$DOORBELL_TYPE_NONE) {
                                    $this->SetValue('Doorbell', $doorbell_type);
                                    $this->MaintainTimer('DoorbellRelease', self::$DOORBELL_RELEASE * 1000);
                                    $this->SendDebug(__FUNCTION__, 'doorbell=' . $doorbell_type, 0);
                                }

                                $cur_notification = [
                                    'tstamp'       => $now,
                                    'id'           => $event_id,
                                    'push_type'    => $push_type,
                                    'event_type'   => $event_type,
                                    'message'      => $message,
                                ];

                                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ', event_type=' . $event_type . ', sub_type=' . $sub_type . ' => ' . $this->MaskDebug($cur_notification), 0);

                                $cur_notifications[] = $cur_notification;
                                $new_notifications[] = $cur_notification;
                                break;
                            case 'alert':
                            case 'daily_summary':
                            case 'topology_changed':
                            case 'webhook_activation':
                            case 'webhook_deletion':
                                $err = 'ignore push_type "' . $push_type . '", data=' . print_r($notification, true);
                                $this->SendDebug(__FUNCTION__, $err, 0);
                                break;
                            default:
                                $err = 'unknown push_type "' . $push_type . '", data=' . print_r($notification, true);
                                $this->SendDebug(__FUNCTION__, $err, 0);
                                break;
                        }
                    }

                    if ($cur_notifications != []) {
                        usort($cur_notifications, ['NetatmoSecurityCamera', 'cmp_events']);
                        $s = json_encode($cur_notifications);
                    } else {
                        $s = '';
                    }
                    $this->SetMediaContent('Notifications', $s);

                    $n_new_notifications = count($new_notifications);

                    if ($n_new_notifications > 0) {
                        $with_last_notification = $this->ReadPropertyBoolean('with_last_notification');
                        if ($with_last_notification) {
                            $this->SetValue('LastNotification', $now);
                        }
                        $notify_script = $this->ReadPropertyInteger('notify_script');
                        if (IPS_ScriptExists($notify_script)) {
                            $opts = [
                                'InstanceID'        => $this->InstanceID,
                                'new_notifications' => json_encode($new_notifications)
                            ];
                            $r = IPS_RunScriptWaitEx($notify_script, $opts);
                            $this->SendDebug(__FUNCTION__, 'notify_script=' . IPS_GetName($notify_script) . ', ret=' . $r, 0);
                        }
                    }
                    break;
                default:
                    $err = 'unknown source "' . $source . '"';
                    $this->SendDebug(__FUNCTION__, $err, 0);
                    $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                    break;
            }
        }

        $this->MaintainStatus(IS_ACTIVE);
        $this->SendDebug(__FUNCTION__, ' ... done', 0);

        return '';
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = true;
        switch ($ident) {
            case 'doCleanupPath':
                $this->doCleanupPath();
                break;
            case 'doLoadTimelapse':
                $this->doLoadTimelapse();
                break;
            case 'doMotionRelease':
                $this->doMotionRelease();
                break;
            case 'doDoorbellRelease':
                $this->doDoorbellRelease();
                break;
            case 'GenerateHookKey':
                $key = bin2hex(random_bytes(16));
                $this->UpdateFormField('hook_key', 'value', $key);
                $this->UpdateFormField('hook_key_plain', 'value', $key);
                break;
            default:
                $r = false;
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }

        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }

        $this->SendDebug(__FUNCTION__, 'ident=' . $ident . ', value=' . $value . ', product_type=' . $product_type, 0);
        switch ($ident) {
            case 'LightAction':
                if ($with_light) {
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value, 0);
                    if ($this->SwitchLight($value)) {
                        $this->SetValue('LightmodeStatus', $value);
                        if ($value == self::$LIGHT_STATUS_ON) {
                            $v = self::$LIGHT_STATUS_OFF;
                        } else {
                            $v = self::$LIGHT_STATUS_ON;
                        }
                        $this->SetValue('LightAction', $v);
                    }
                } else {
                    $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident . ' for product ' . $product_type, 0);
                }
                break;
            case 'LightIntensity':
                if ($with_light) {
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value, 0);
                    if ($this->DimLight($value)) {
                        $this->SetValue('LightIntensity', $value);
                    }
                } else {
                    $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident . ' for product ' . $product_type, 0);
                }
                break;
            case 'CameraAction':
                if ($with_camera_status) {
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value, 0);
                    if ($this->SwitchCamera($value)) {
                        $this->SetValue('CameraStatus', $value);
                        if ($value == self::$CAMERA_STATUS_ON) {
                            $v = self::$CAMERA_STATUS_OFF;
                        } else {
                            $v = self::$CAMERA_STATUS_ON;
                        }
                        $this->SetValue('CameraAction', $v);
                    }
                } else {
                    $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident . ' for product ' . $product_type, 0);
                }
                break;
            case 'SirenAction':
                if ($with_siren) {
                    $this->SendDebug(__FUNCTION__, $ident . '=' . $value, 0);
                    $this->SwitchSiren($value);
                } else {
                    $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident . ' for product ' . $product_type, 0);
                }
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
    }

    private function build_url($url, $params)
    {
        $p = '';
        if (is_array($params)) {
            $r = [];
            foreach ($params as $param => $value) {
                if (is_array($value)) {
                    foreach ($value as $v) {
                        $r[] = $param . '=' . rawurlencode(strval($v));
                    }
                } elseif (is_null($value)) {
                    $r[] = $param;
                } else {
                    $r[] = $param . '=' . rawurlencode(strval($value));
                }
            }
            if ($r != []) {
                $p = '?' . implode('&', $r);
            }
        }
        return $url . $p;
    }

    private function build_header($headerfields)
    {
        $header = [];
        foreach ($headerfields as $key => $value) {
            $header[] = $key . ': ' . $value;
        }
        return $header;
    }

    public function SwitchLight(int $mode)
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }
        if ($with_light == false) {
            $this->SendDebug(__FUNCTION__, 'function unavail for product ' . $product_type, 0);
            return false;
        }

        switch ($mode) {
            case self::$LIGHT_STATUS_OFF:
                $value = 'off';
                break;
            case self::$LIGHT_STATUS_ON:
                $value = 'on';
                break;
            case self::$LIGHT_STATUS_AUTO:
                $value = 'auto';
                break;
            default:
                $err = 'unknown mode "' . $mode . '"';
                $this->SendDebug(__FUNCTION__, $err, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                return false;
        }

        $r = $this->SetState('floodlight', $value);
        return $r;
    }

    public function DimLight(int $intensity): bool
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }
        if ($with_light == false) {
            $this->SendDebug(__FUNCTION__, 'function unavail for product ' . $product_type, 0);
            return false;
        }

        $url = $this->determineLocalUrl();
        if ($url == false) {
            $err = 'no local url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $intensity = intval($intensity);
        if ($intensity > 100 || $intensity < 0) {
            $err = 'linght-intensity range from 0 to 100';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/command/floodlight_set_config?config=' . urlencode('{"intensity":"' . $intensity . '"}');

        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlGet', 'Url' => $url];
        $data = $this->CommonSendDataToParent($SendData);

        $this->SendDebug(__FUNCTION__, 'url=' . $url . ', got data=' . $this->MaskDebug($data), 0);

        $jdata = @json_decode((string) $data, true);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'no valid response from gateway', 0);
            return false;
        }
        $status = $this->GetArrayElem($jdata, 'status', '');
        if ($status != 'ok') {
            $this->SendDebug(__FUNCTION__, 'got status "' . $status . '", msg=' . print_r($this->GetArrayElem($jdata, 'msg', ''), true), 0);
            return false;
        }
        return true;
    }

    private function GetLightConfig(): bool
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_type = $this->ReadPropertyString('product_type');
        if ($product_type != 'NOC') {
            $this->SendDebug(__FUNCTION__, 'not aviable for product ' . $product_type, 0);
            return false;
        }

        $url = $this->determineLocalUrl();
        if ($url == false) {
            $err = 'no local url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/command/floodlight_get_config';

        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlGet', 'Url' => $url];
        $data = $this->CommonSendDataToParent($SendData);

        $this->SendDebug(__FUNCTION__, 'url=' . $url . ', got data=' . $this->MaskDebug($data), 0);

        $jdata = @json_decode((string) $data, true);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'no valid response from gateway', 0);
            return false;
        }
        if ($this->GetArrayElem($jdata, 'status', '') == 'ok') {
            $jdata = @json_decode((string) $this->GetArrayElem($jdata, 'data', ''), true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);

            $intensity = $this->GetArrayElem($jdata, 'intensity', '');
            if ($intensity != '') {
                $this->SetValue('LightIntensity', $intensity);
            }
        }

        return true;
    }

    public function SwitchCamera(int $mode)
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }
        if ($with_camera_status == false) {
            $this->SendDebug(__FUNCTION__, 'function unavail for product ' . $product_type, 0);
            return false;
        }

        switch ($mode) {
            case self::$CAMERA_STATUS_OFF:
                $value = 'off';
                break;
            case self::$CAMERA_STATUS_ON:
                $value = 'on';
                break;
            default:
                $err = 'unknown mode "' . $mode . '"';
                $this->SendDebug(__FUNCTION__, $err, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                return false;
        }

        $r = $this->SetState('monitoring', $value);
        return $r;
    }

    public function SwitchSiren(int $mode)
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_type = $this->ReadPropertyString('product_type');

        $cap = $this->GetCapabilities();
        foreach ($cap as $k => $v) {
            ${$k} = $v;
        }
        if ($with_siren == false) {
            $this->SendDebug(__FUNCTION__, 'function unavail for product ' . $product_type, 0);
            return false;
        }

        switch ($mode) {
            case self::$SIREN_STATUS_OFF:
                $value = 'no_sound';
                break;
            case self::$SIREN_STATUS_ON:
                $value = 'sound';
                break;
            default:
                $err = 'unknown mode "' . $mode . '"';
                $this->SendDebug(__FUNCTION__, $err, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                return false;
        }

        $r = $this->SetState('siren_status', $value);
        return $r;
    }

    private function SetState($state, $value)
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_id = $this->ReadPropertyString('product_id');
        $home_id = $this->ReadPropertyString('home_id');

        $url = 'https://' . self::$api_server . '/api/setstate';

        $postdata = [
            'home' => [
                'id'      => $home_id,
                'modules' => [
                    [
                        'id'   => $product_id,
                        $state => $value,
                    ],
                ],
            ],
        ];

        $pdata = json_encode($postdata);

        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlPostWithAuth', 'Url' => $url, 'PostData' => $pdata];
        $data = $this->CommonSendDataToParent($SendData);

        $this->SendDebug(__FUNCTION__, 'url=' . $url . ', got data=' . $this->MaskDebug($data), 0);

        $jdata = @json_decode((string) $data, true);
        $status = $jdata['status'] ?? 'error';

        return $status == 'ok';
    }

    public function DeleteEvent(string $event_id)
    {
        if ($this->HasActiveParent() == false) {
            $this->SendDebug(__FUNCTION__, 'has no active parent/gateway', 0);
            $log_no_parent = $this->ReadPropertyBoolean('log_no_parent');
            if ($log_no_parent) {
                $this->LogMessage($this->Translate('Instance has no active gateway'), KL_WARNING);
            }
            return false;
        }

        $product_id = $this->ReadPropertyString('product_id');
        $home_id = $this->ReadPropertyString('home_id');

        $event = false;
        $data = $this->GetEvents();
        $events = @json_decode((string) $data, true);
        if (is_array($events) == false) {
            $this->SendDebug(__FUNCTION__, 'no events available', 0);
            return false;
        }
        foreach ($events as $e) {
            if ($event_id == $e['id']) {
                $event = $e;
                break;
            }
        }

        if ($event == false) {
            $this->SendDebug(__FUNCTION__, 'event_id ' . $event_id . ' not found', 0);
            return false;
        }
        if (isset($event['deleted']) && $event['deleted']) {
            $this->SendDebug(__FUNCTION__, 'event_id ' . $event_id . ' found but deleted', 0);
            return false;
        }

        $url = 'https://' . self::$api_server . '/api/deleteevent';

        $postdata = [
            'home_id'   => $home_id,
            'camera_id' => $product_id,
            'event_id'  => $event_id,
        ];
        $pdata = json_encode($postdata);

        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlPostWithAuth', 'Url' => $url, 'PostData' => $pdata];
        $data = $this->CommonSendDataToParent($SendData);

        $this->SendDebug(__FUNCTION__, 'url=' . $url . ', got data=' . $this->MaskDebug($data), 0);

        $jdata = @json_decode((string) $data, true);
        $status = $jdata['status'] ?? 'error';
        $this->SendDebug(__FUNCTION__, 'event_id ' . $event_id . ' deleted => ' . $status, 0);

        if ($status == 'ok') {
            for ($i = 0; $i < count($events); $i++) {
                if ($events[$i]['id'] == $event_id) {
                    $events[$i]['deleted'] = true;
                    break;
                }
            }
            $this->SetMediaContent('Events', json_encode($events));
        }

        return $status == 'ok';
    }

    private function cmp_events($a, $b)
    {
        $a_tstamp = $a['tstamp'];
        $b_tstamp = $b['tstamp'];
        if ($a_tstamp != $b_tstamp) {
            return ($a_tstamp < $b_tstamp) ? -1 : 1;
        }
        $a_id = $a['id'];
        $b_id = $b['id'];
        return (strcmp($a_id, $b_id) < 0) ? -1 : 1;
    }

    private function determineVpnUrl()
    {
        $vpn_url = $this->GetBuffer('vpn_url');
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('vpn_url=' . $vpn_url), 0);
        return $vpn_url;
    }

    private function determineLocalUrl()
    {
        $with_local_detection = $this->ReadPropertyBoolean('with_local_detection');

        // is_local von Netatmo unzuverlässig, daher bewusst ignoriert
        // $is_local = $this->GetBuffer('is_local');
        $is_local = true;
        if ($is_local == false) {
            if ($with_local_detection) {
                if ($this->GetValue('InLocalNetwork') != false) {
                    $this->SetValue('InLocalNetwork', false);
                }
            }
            $this->SendDebug(__FUNCTION__, 'is_local=' . $is_local, 0);
            return false;
        }

        $local_url = $this->GetBuffer('local_url');
        if ($local_url != '') {
            if ($with_local_detection) {
                if ($this->GetValue('InLocalNetwork') != true) {
                    $this->SetValue('InLocalNetwork', true);
                }
            }
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('is_local=' . $is_local . ', local_url=' . $local_url), 0);
            return $local_url;
        }

        $vpn_url = $this->GetBuffer('vpn_url');
        if ($vpn_url == '') {
            $this->SendDebug(__FUNCTION__, 'is_local=' . $is_local . ', no vpn_url', 0);
            return false;
        }

        $s = 'vpn_url=' . $vpn_url;
        $url = $vpn_url . '/command/ping';
        $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlGet', 'Url' => $url];
        $data = $this->CommonSendDataToParent($SendData);
        if ($data != '') {
            $jdata = @json_decode((string) $data, true);
            $response = @json_decode((string) $this->GetArrayElem($jdata, 'data', ''), true);
            $s .= ', vpn response=' . print_r($response, true);
            $local_url1 = $this->GetArrayElem($response, 'local_url', '');
            if ($local_url1 != '' && preg_match('#^.*://([^/]*)#', $local_url1, $r)) {
                $ip = $this->determineIp($r[1]);
                $localCIDRs = $this->ReadPropertyString('localCIDRs');
                if ($localCIDRs != '') {
                    $match = false;
                    $cidrs = explode(';', $localCIDRs);
                    foreach ($cidrs as $cidr) {
                        $match = $this->ipInCIDR($ip, $cidr);
                        if ($match) {
                            break;
                        }
                    }
                    if ($match == false) {
                        $s .= ', ip is not local';
                        $local_url1 = '';
                    }
                }
            }
            if ($local_url1 != '') {
                $url = $local_url1 . '/command/ping';
                $SendData = ['DataID' => '{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}', 'Function' => 'CmdUrlGet', 'Url' => $url];
                $data = $this->CommonSendDataToParent($SendData);
                if ($data != '') {
                    $jdata = @json_decode((string) $data, true);
                    $response = @json_decode((string) $this->GetArrayElem($jdata, 'data', ''), true);
                    $s .= ', local response=' . print_r($response, true);
                    $local_url2 = $this->GetArrayElem($response, 'local_url', '');
                    if ($local_url1 == $local_url2) {
                        $local_url = $local_url1;
                    }
                } else {
                    $s .= ', no local response';
                }
            }
        } else {
            $s .= ', no vpn response';
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug($s), 0);

        $this->SetBuffer('local_url', $local_url);

        if ($with_local_detection) {
            $this->SetValue('InLocalNetwork', $local_url != '');
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('is_local=' . $is_local . ', local_url=' . $local_url), 0);
        return $local_url;
    }

    private function determineUrl()
    {
        $url = $this->determineLocalUrl();
        if ($url == false) {
            $url = $this->determineVpnUrl();
        }
        return $url;
    }

    public function GetVpnUrl()
    {
        $url = $this->determineVpnUrl();
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetLocalUrl()
    {
        $url = $this->determineLocalUrl();
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetLiveVideoUrl(string $resolution, bool $preferLocal): false|string
    {
        if (!in_array($resolution, ['poor', 'low', 'medium', 'high'])) {
            $err = 'unknown resolution "' . $resolution . '"';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        /*
        $prefer_local_url = $this->ReadPropertyBoolean('prefer_local_url');
        $url = ($preferLocal && $prefer_local_url) ? $this->determineLocalUrl() : false;
        if ($url == false) {
            $url = $this->determineVpnUrl();
        }
         */
        $url = $this->determineVpnUrl();
        if ($url == false) {
            $err = 'no url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/live/files/' . $resolution . '/index.m3u8';
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetLiveSnapshotUrl(bool $preferLocal): false|string
    {
        /*
        $prefer_local_url = $this->ReadPropertyBoolean('prefer_local_url');
        $url = ($preferLocal && $prefer_local_url) ? $this->determineLocalUrl() : false;
        if ($url == false) {
            $url = $this->determineVpnUrl();
        }
         */
        $url = $this->determineVpnUrl();
        if ($url == false) {
            $err = 'no url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/live/snapshot_720.jpg';
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetVideoUrl(string $video_id, string $resolution, bool $preferLocal): false|string
    {
        if (!in_array($resolution, ['poor', 'low', 'medium', 'high'])) {
            $err = 'unknown resolution "' . $resolution . '"';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $prefer_local_url = $this->ReadPropertyBoolean('prefer_local_url');
        $url = ($preferLocal && $prefer_local_url) ? $this->determineLocalUrl() : false;
        if ($url == false) {
            $url = $this->determineVpnUrl();
        }
        if ($url == false) {
            $err = 'no url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/vod/' . $video_id . '/files/' . $resolution . '/index.m3u8';
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetPictureUrl(string $id, string $key)
    {
        $url = false;
        if ($id != '' && $key != '') {
            $params = [
                'image_id' => $id,
                'key'      => $key,
            ];
            $url = $this->build_url('https://' . self::$api_server . '/api/getcamerapicture', $params);
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetPictureUrl4Filename(string $filename, bool $preferLocal): false|string
    {
        $prefer_local_url = $this->ReadPropertyBoolean('prefer_local_url');
        $url = ($preferLocal && $prefer_local_url) ? $this->determineLocalUrl() : false;
        if ($url == false) {
            $url = $this->determineVpnUrl();
        }
        if ($url == false) {
            $err = 'no url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/' . $filename;
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function GetSnapshotFilename4Event(string $event_id)
    {
        $path = $this->GetImageCachePath('snapshot-' . $event_id);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetVignetteFilename4Event(string $event_id)
    {
        $path = $this->GetImageCachePath('vignette-' . $event_id);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetSnapshotFilename4Subevent(string $subevent_id)
    {
        $path = $this->GetImageCachePath('snapshot-' . $subevent_id);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetVignetteFilename4Subevent(string $subevent_id)
    {
        $path = $this->GetImageCachePath('vignette-' . $subevent_id);
        $this->SendDebug(__FUNCTION__, 'path=' . $path, 0);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetSnapshotFilename4Notification(string $notification_id)
    {
        $path = $this->GetImageCachePath('snapshot-' . $notification_id);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetVignetteFilename4Notification(string $notification_id)
    {
        $path = $this->GetImageCachePath('vignette-' . $notification_id);
        if ($path != false && file_exists($path) == false) {
            $path = false;
        }
        return $path;
    }

    public function GetEvents()
    {
        $data = $this->GetMediaContent('Events');
        return $data;
    }

    public function GetNotifications()
    {
        $data = $this->GetMediaContent('Notifications');
        return $data;
    }

    public function GetTimeline(bool $withDeleted): string|false
    {
        $data = $this->GetEvents();
        $events = @json_decode((string) $data, true);
        if ($events == false) {
            $events = [];
        }

        $data = $this->GetNotifications();
        $notifications = @json_decode((string) $data, true);
        if ($notifications == false) {
            $notifications = [];
        }

        $n_events = count($events);
        $last_new_ts = $n_events > 0 ? $events[$n_events - 1]['tstamp'] : 0;

        $timeline = [];

        foreach ($events as $event) {
            $deleted = $event['deleted'] ?? false;
            if ($withDeleted == false && $deleted == true) {
                continue;
            }
            $event_types = [];
            if (isset($event['event_type'])) {
                $event_types[] = $event['event_type'];
            }
            if (isset($event['subevents'])) {
                $subevents = $event['subevents'];
                foreach ($subevents as $subevent) {
                    $event_type = $subevent['event_type'];
                    if (!in_array($event_type, $event_types)) {
                        $event_types[] = $event_type;
                    }
                }
            }
            $event['event_types'] = $event_types;
            $timeline[] = $event;
        }

        $n_add_notifications = 0;
        foreach ($notifications as $notification) {
            $id = $notification['id'];
            $tstamp = $notification['tstamp'];
            $event_type = $notification['event_type'] ?? '';
            $subevent_id = $notification['subevent_id'] ?? '';

            if ($id != '') {
                $tstamp = $notification['tstamp'];
                if ($tstamp < $last_new_ts) {
                    continue;
                }
            }

            $fnd = false;
            foreach ($events as $event) {
                if ($event['id'] == $id) {
                    $fnd = true;
                    break;
                }
                if ($event['tstamp'] == $tstamp && isset($event['event_type']) && $event['event_type'] == $event_type) {
                    $fnd = true;
                    break;
                }
                if (isset($event['subevents'])) {
                    foreach ($event['subevents'] as $subevent) {
                        if ($subevent['id'] == $subevent_id) {
                            $fnd = true;
                            break;
                        }
                    }
                }
                if ($fnd) {
                    break;
                }
            }
            if (!$fnd) {
                $timeline[] = $notification;
                $n_add_notifications++;
            }
        }

        if ($timeline != []) {
            usort($timeline, ['NetatmoSecurityCamera', 'cmp_events']);
        }

        $n_events = count($events);
        $n_timeline = count($timeline);

        $this->SendDebug(__FUNCTION__, 'n_timeline=' . $n_timeline . ' (events=' . $n_events . ', add notifications=' . $n_add_notifications . ')', 0);
        return json_encode($timeline);
    }

    public function MergeTimeline(string $total_timeline, string $add_timeline, string $tag): string|false
    {
        $jtotal_timeline = json_decode($total_timeline, true);
        if ($jtotal_timeline == false) {
            $jtotal_timeline = [];
        }

        $jadd_timeline = json_decode($add_timeline, true);
        if ($jadd_timeline != false) {
            foreach ($jadd_timeline as $jt) {
                if (!isset($jt['tag'])) {
                    $jt['tag'] = $tag;
                }
                $jtotal_timeline[] = $jt;
            }
        }

        usort($jtotal_timeline, ['NetatmoSecurityCamera', 'cmp_events']);

        return json_encode($jtotal_timeline);
    }

    public function GetVideoFilename(string $video_id, int $tstamp): false|string
    {
        $ftp_path = $this->ReadPropertyString('ftp_path');
        if ($ftp_path == '') {
            $this->SendDebug(__FUNCTION__, '"ftp_path" is not defined', 0);
            return false;
        }

        if ($video_id == '') {
            $this->SendDebug(__FUNCTION__, 'empty video_id "' . $video_id . '"', 0);
            return false;
        }
        $ids = explode('-', $video_id);
        if ($ids == false) {
            $this->SendDebug(__FUNCTION__, 'invalid video_id "' . $video_id . '"', 0);
            return false;
        }
        $id = $ids[0];

        $path = $this->GetUserDir(true) . $ftp_path;
        if (substr($path, -1) != DIRECTORY_SEPARATOR) {
            $path .= DIRECTORY_SEPARATOR;
        }

        for ($i = 0, $ok = false; $i < 2 && !$ok; $i++) {
            $y = date('Y', $tstamp);
            $m = date('m', $tstamp);
            $d = date('d', $tstamp);
            $H = date('H', $tstamp);
            $M = date('i', $tstamp);

            $filename = $path;
            $filename .= $y . DIRECTORY_SEPARATOR . $m . DIRECTORY_SEPARATOR . $d . DIRECTORY_SEPARATOR;
            $filename .= $y . '-' . $m . '-' . $d . '-' . $H . '.' . $M . '-' . $id . '.mp4';

            $ok = is_file($filename);
            if (!$ok) {
                // der zeitpunkt der Erstellung der Datei ist nkcht unbedingt der des Sub-Events
                $tstamp += 30;
            }
        }

        $this->SendDebug(__FUNCTION__, 'tstamp=' . date('d.m.Y H:i:s', $tstamp) . ', video_id=' . $video_id . ', filename=' . $filename . ' => ' . ($ok ? 'exists' : 'MISSING'), 0);

        return $ok ? $filename : false;
    }

    public function SearchNotification(string $id)
    {
        $notification = false;
        $s = $this->GetMediaContent('Notifications');
        $notifications = @json_decode($s, true);
        if (is_array($notifications) == false) {
            $notifications = [];
        }
        foreach ($notifications as $n) {
            if ($n['id'] == $id) {
                $notification = $n;
                break;
            }
        }
        $this->SendDebug(__FUNCTION__, 'id=' . $id . ', notification=' . $this->MaskDebug($notification), 0);
        return $notification;
    }

    public function GetSnapshotUrl4Notification(string $notification_id, bool $preferLocal)
    {
        $url = false;
        $notification = $this->SearchNotification($notification_id);
        if ($notification != false) {
            if (isset($notification['snapshot'])) {
                $snapshot = $notification['snapshot'];
                $path = $this->GetSnapshotFilename4Notification($notification_id);
                if ($path != false) {
                    $params = [
                        'notification_id' => $notification_id,
                        'content'         => true,
                    ];
                    $url = $this->BuildHookUrl('snapshot', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('notification_id=' . $notification_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetVignetteUrl4Notification(string $notification_id, bool $preferLocal)
    {
        $url = false;
        $notification = $this->SearchNotification($notification_id);
        if ($notification != false) {
            if (isset($notification['vignette'])) {
                $vignette = $notification['vignette'];
                $path = $this->GetVignetteFilename4Notification($notification_id);
                if ($path != false) {
                    $params = [
                        'notification_id' => $notification_id,
                        'content'         => true,
                    ];
                    $url = $this->BuildHookUrl('vignette', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('notification_id=' . $notification_id . ', url=' . $url), 0);
        return $url;
    }

    public function SearchEvent(string $event_id)
    {
        $event = false;
        $s = $this->GetMediaContent('Events');
        $events = @json_decode($s, true);
        if (is_array($events) == false) {
            $events = [];
        }
        foreach ($events as $e) {
            if ($e['id'] == $event_id) {
                $event = $e;
                break;
            }
        }
        $this->SendDebug(__FUNCTION__, 'event_id=' . $event_id . ', event=' . $this->MaskDebug($event), 0);
        return $event;
    }

    public function SearchSubEvent(string $subevent_id)
    {
        $subevent = false;
        $s = $this->GetMediaContent('Events');
        $events = @json_decode($s, true);
        if (is_array($events) == false) {
            $events = [];
        }
        foreach ($events as $event) {
            if (!isset($event['subevents'])) {
                continue;
            }
            foreach ($event['subevents'] as $e) {
                if ($e['id'] == $subevent_id) {
                    $subevent = $e;
                    break;
                }
            }
            if ($subevent != false) {
                break;
            }
        }
        $this->SendDebug(__FUNCTION__, 'subevent_id=' . $subevent_id . ', subevent=' . $this->MaskDebug($subevent), 0);
        return $subevent;
    }

    public function GetVideoUrl4Event(string $event_id, string $resolution, bool $preferLocal)
    {
        global $_SERVER;

        $url = false;
        $event = $this->SearchEvent($event_id);
        if ($event != false) {
            if (isset($event['video_id'])) {
                $video_id = $event['video_id'];
                $tstamp = $event['tstamp'];

                $searchFile = $tstamp != '';
                if (!isset($_SERVER['HTTP_USER_AGENT']) || !isset($_SERVER['HTTP_HOST'])) {
                    $searchFile = false;
                }
                if ($searchFile) {
                    $filename = $this->GetVideoFilename($video_id, $tstamp);
                    $this->SendDebug(__FUNCTION__, 'filename=' . $filename, 0);
                    if ($filename != '') {
                        $path = $this->GetUserDir(true);
                        if ($path == substr($filename, 0, strlen($path))) {
                            $path = DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . substr($filename, strlen($path));
                            if ($preferLocal) {
                                $url = $this->GetLocalServerUrl();
                            }
                            if ($url == false) {
                                $url = $this->GetServerUrl();
                            }
                            if ($url == false && isset($_SERVER['HTTP_HOST'])) {
                                $url = isset($_SERVER['HTTPS']) && !empty($_SERVER['HTTPS']) ? 'https' : 'http';
                                $url .= '://' . $_SERVER['HTTP_HOST'];
                            }
                            if ($url != false) {
                                $url .= $path;
                            }
                        }
                    }
                }
                if ($url == false) {
                    $url = $this->GetVideoUrl($video_id, $resolution, $preferLocal);
                }
            }
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('event_id=' . $event_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetSnapshotUrl4Event(string $event_id, bool $preferLocal)
    {
        $url = false;
        $event = $this->SearchEvent($event_id);
        if ($event != false) {
            if (isset($event['snapshot'])) {
                $snapshot = $event['snapshot'];
                $path = $this->GetSnapshotFilename4Event($event_id);
                if ($path != false) {
                    $params = [
                        'event_id'   => $event_id,
                        'content'    => true,
                    ];
                    $url = $this->BuildHookUrl('snapshot', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('event_id=' . $event_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetVignetteUrl4Event(string $event_id, bool $preferLocal)
    {
        $url = false;
        $event = $this->SearchEvent($event_id);
        if ($event != false) {
            if (isset($event['vignette'])) {
                $vignette = $event['vignette'];
                $path = $this->GetVignetteFilename4Event($event_id);
                if ($path != false) {
                    $params = [
                        'event_id'   => $event_id,
                        'content'    => true,
                    ];
                    $url = $this->BuildHookUrl('vignette', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('event_id=' . $event_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetSnapshotUrl4Subevent(string $subevent_id, bool $preferLocal)
    {
        $url = false;
        $subevent = $this->SearchSubEvent($subevent_id);
        if ($subevent != false) {
            if (isset($subevent['snapshot'])) {
                $snapshot = $subevent['snapshot'];
                $path = $this->GetSnapshotFilename4Subevent($subevent_id);
                if ($path != false) {
                    $params = [
                        'subevent_id' => $subevent_id,
                        'content'     => true,
                    ];
                    $url = $this->BuildHookUrl('snapshot', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('subevent_id=' . $subevent_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetVignetteUrl4Subevent(string $subevent_id, bool $preferLocal)
    {
        $url = false;
        $subevent = $this->SearchSubEvent($subevent_id);
        $this->SendDebug(__FUNCTION__, 'subevent=' . $this->MaskDebug($subevent), 0);
        if ($subevent != false) {
            if (isset($subevent['vignette'])) {
                $vignette = $subevent['vignette'];
                $path = $this->GetVignetteFilename4Subevent($subevent_id);
                if ($path != false) {
                    $params = [
                        'subevent_id' => $subevent_id,
                        'content'     => true,
                    ];
                    $url = $this->BuildHookUrl('vignette', $params);
                }
            }
        }

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('subevent_id=' . $subevent_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetPersonUrl(string $person_id, bool $preferLocal)
    {
        $url = false;
        $path = $this->GetImageCachePath('person-' . $person_id);
        if ($path != false && file_exists($path)) {
            $params = [
                'person_id'  => $person_id,
                'content'    => true,
            ];
            $url = $this->BuildHookUrl('person', $params);
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('person_id=' . $person_id . ', url=' . $url), 0);
        return $url;
    }

    public function GetFaceUrl(string $face_id, bool $preferLocal)
    {
        $url = false;
        $path = $this->GetImageCachePath('face-' . $face_id);
        if ($path != false && file_exists($path)) {
            $params = [
                'face_id'    => $face_id,
                'content'    => true,
            ];
            $url = $this->BuildHookUrl('face', $params);
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('face_id=' . $face_id . ', url=' . $url), 0);
        return $url;
    }

    // URL zum WebHook dieser Instanz, mit Zugangsschlüssel (sofern gesetzt)
    private function BuildHookUrl(string $command, array $params): string
    {
        $key = $this->ReadPropertyString('hook_key');
        if ($key != '') {
            $params['key'] = $key;
        }
        return $this->build_url($this->GetServerUrl() . $this->ReadPropertyString('hook') . '/' . $command, $params);
    }

    // Aufruf aus dem lokalen Netz? Nur die Absenderadresse der Verbindung zählt (X-Forwarded-For kann jeder setzen);
    // Aufrufe über Symcon Connect kommen als 127.0.0.1 an und gelten nicht als lokal
    private function HookCallIsLocal(): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // IPv4-Adresse in IPv6-Schreibweise (Dual-Stack)
        if (strtolower(substr($ip, 0, 7)) == '::ffff:' && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ip = substr($ip, 7);
        }
        if ($ip == '::1' || substr($ip, 0, 4) == '127.') {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false) {
            return true;
        }
        $localCIDRs = $this->ReadPropertyString('localCIDRs');
        if ($localCIDRs != '') {
            foreach (explode(';', $localCIDRs) as $cidr) {
                if ($this->ipInCIDR($ip, $cidr)) {
                    return true;
                }
            }
        }
        return false;
    }

    // Zugriff auf den WebHook: ohne Zugangsschlüssel offen (Bestandsinstallationen, Warnung im Formular),
    // sonst nur aus dem lokalen Netz oder mit passendem Parameter "key"
    private function HookAccessAllowed(): bool
    {
        $key = $this->ReadPropertyString('hook_key');
        if ($key == '') {
            return true;
        }
        if (hash_equals($key, (string) ($_GET['key'] ?? ''))) {
            return true;
        }
        return $this->HookCallIsLocal();
    }

    private function ipInCIDR($ip, $cidr)
    {
        if ($ip == false || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }
        $parts = explode('/', trim((string) $cidr), 2);
        $ip_net = ip2long($parts[0]);
        if ($ip_net === false) {
            return false;
        }
        $mask = $parts[1] ?? '32';
        if (filter_var($mask, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ip_mask = ip2long($mask);
        } elseif (preg_match('/^[0-9]{1,2}$/', $mask) === 1 && (int) $mask <= 32) {
            $ip_mask = (int) $mask == 0 ? 0 : ~((1 << (32 - (int) $mask)) - 1);
        } else {
            return false;
        }
        $ip_ip = ip2long($ip);
        return ($ip_ip & $ip_mask) == ($ip_net & $ip_mask);
    }

    private function determineIp($host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ip = $host;
        } else {
            $ip = gethostbyname($host);
            if ($host == $ip) {
                $ip = false;
            }
        }
        return $ip;
    }

    private function buildHtml($url)
    {
        $html = '<html>';
        if (preg_match('/\.mp4$/', $url)) {
            $html .= '<head>';
            $html .= '<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">';
            $html .= '<meta http-equiv="refresh" content="0; url=' . $url . '">';
            $html .= '</head>';
            $html .= '<body>';
            $html .= '<video>';
            $html .= '  <source src="' . $url . '" type="video/mp4" />';
            $html .= '</video>';
            $html .= '</body>';
        } elseif (preg_match('/\.m3u8$/', $url)) {
            $html .= '<head>';
            $html .= '<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">';
            $html .= '<meta http-equiv="refresh" content="0; url=' . $url . '">';
            $html .= '</head>';
            $html .= '<body>';
            $html .= '</body>';
        } elseif (preg_match('/\.jpg$/', $url)) {
            $html .= '<head>';
            $html .= '<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">';
            $html .= '<meta http-equiv="refresh" content="0; url=' . $url . '">';
            $html .= '</head>';
            $html .= '<body>';
            $html .= '</body>';
        } else {
            $html .= '<head>';
            $html .= '<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">';
            $html .= '<meta http-equiv="refresh" content="0; url=' . $url . '">';
            $html .= '</head>';
            $html .= '<body>';
            $html .= '</body>';
        }
        $html .= '</html>';

        return $html;
    }

    protected function ProcessHookData(): void
    {
        $this->SendDebug(__FUNCTION__, '_SERVER=' . $this->MaskDebug($_SERVER), 0);
        $this->SendDebug(__FUNCTION__, '_GET=' . $this->MaskDebug($_GET), 0);

        $root = realpath(__DIR__);
        $uri = $_SERVER['REQUEST_URI'];
        if (substr($uri, -1) == '/') {
            $err = 'hook ends with /';
            $this->SendDebug(__FUNCTION__, 'fatal: uri=' . $uri . ' => ' . $err, 0);
            http_response_code(404);
            die($err);
        }

        $hook = $this->ReadPropertyString('hook');
        if ($hook == '') {
            $err = 'no hook defined';
            $this->SendDebug(__FUNCTION__, 'fatal: hook=' . $hook . ' => ' . $err, 0);
            http_response_code(404);
            die($err);
        }
        if (substr($uri, -1) != '/') {
            $hook .= '/';
        }

        $path = parse_url($uri, PHP_URL_PATH);
        $basename = substr($path, strlen($hook));
        $command = $basename;
        if (substr($command, 0, 1) == '/') {
            $command = substr($command, 1);
        }
        $this->SendDebug(__FUNCTION__, 'command="' . $command . '"', 0);

        // Symbole (imgs/...) sind frei abrufbar, alles andere nur mit Berechtigung
        if (substr($command, 0, 5) == 'imgs/') {
            $imgs = realpath($root . '/imgs');
            $path = realpath($root . '/' . $command);
            if ($imgs === false || $path === false || substr($path, 0, strlen($imgs) + 1) != $imgs . '/' || is_file($path) == false) {
                http_response_code(404);
                die('File not found!');
            }
            header('Content-Type: ' . $this->GetMimeType(pathinfo($path, PATHINFO_EXTENSION)));
            readfile($path);
            return;
        }
        if ($this->HookAccessAllowed() == false) {
            $this->SendDebug(__FUNCTION__, 'access denied (missing/invalid key, remote=' . ($_SERVER['REMOTE_ADDR'] ?? '') . ')', 0);
            http_response_code(403);
            die('Forbidden');
        }
        $resolution = (string) ($_GET['resolution'] ?? 'high');
        if (in_array($resolution, ['poor', 'low', 'medium', 'high']) == false) {
            http_response_code(400);
            die('Invalid resolution');
        }

        $externalIP = $this->ReadPropertyString('externalIP');
        $localCIDRs = $this->ReadPropertyString('localCIDRs');

        if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && $_SERVER['HTTP_X_FORWARDED_FOR'] != '') {
            // ggfs. Liste (Client, Proxy, ...) => erster Eintrag ist der Client
            $ip = $this->determineIp(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]));
            $s = 'HTTP_X_FORWARDED_FOR=' . $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['REMOTE_ADDR']) && $_SERVER['REMOTE_ADDR'] != '') {
            $ip = $this->determineIp($_SERVER['REMOTE_ADDR']);
            $s = 'REMOTE_ADDR=' . $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = false;
            $s = 'HTTP_HOST=' . $_SERVER['HTTP_HOST'];
        }

        $this->SendDebug(__FUNCTION__, 'externalIP=' . $externalIP . ', localCIDRs=' . $localCIDRs . ', ' . $s, 0);

        if ($ip != false) {
            $preferLocal = false;
            if ($localCIDRs != '') {
                $cidrs = explode(';', $localCIDRs);
                foreach ($cidrs as $cidr) {
                    $preferLocal = $this->ipInCIDR($ip, $cidr);
                    if ($preferLocal) {
                        break;
                    }
                }
            }
            if (!$preferLocal && $externalIP != '') {
                $external_ip = $this->determineIp($externalIP);
                if ($external_ip != false) {
                    $preferLocal = $ip === $external_ip;
                }
            }
            $this->SendDebug(__FUNCTION__, 'ip=' . $ip . ', preferLocal=' . $this->bool2str($preferLocal), 0);
        } else {
            $this->SendDebug(__FUNCTION__, 'HTTP_HOST=' . $_SERVER['HTTP_HOST'], 0);
            $preferLocal = !preg_match('/\.ipmagic.de$/', $_SERVER['HTTP_HOST']);
            $this->SendDebug(__FUNCTION__, 'preferLocal=' . $this->bool2str($preferLocal), 0);
        }

        // eine per https aufgerufene Seite (z. B. über IP-Symcon Connect) darf die lokale http-URL der Kamera nicht nachladen (Mixed Content) => VPN-URL
        if ($preferLocal) {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $https = strtolower((string) ($_SERVER['HTTPS'] ?? '')) == 'on'
                || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) == 'https'
                || preg_match('/\.ipmagic\.de(:\d+)?$/', $host) === 1;
            if ($https) {
                $preferLocal = false;
                $this->SendDebug(__FUNCTION__, 'request via https (host=' . $host . ') => preferLocal=false', 0);
            }
        }

        $webhook_script = $this->ReadPropertyInteger('webhook_script');

        $mode = $_GET['result'] ?? 'html';
        $opts = [
            'InstanceID'  => $this->InstanceID,
            'command'     => $command,
            'preferLocal' => $preferLocal,
            '_SERVER'     => json_encode($_SERVER),
            '_GET'        => json_encode($_GET),
        ];

        $url = false;
        $alternate_url = false;

        switch ($command) {
            case 'video':
                if (isset($_GET['live'])) {
                    if ($this->GetValue('CameraStatus') == self::$CAMERA_STATUS_ON) {
                        $resolution = $_GET['resolution'] ?? 'high';
                        $this->SendDebug(__FUNCTION__, 'option: live, resolution=' . $resolution, 0);
                        $url = $this->GetLiveVideoUrl($resolution, $preferLocal);
                    } else {
                        $url = $this->EventType2Icon('off', true);
                    }
                    $alternate_url = $this->GetLiveSnapshotUrl($preferLocal);
                }
                if (isset($_GET['event_id'])) {
                    $event_id = $_GET['event_id'];
                    $resolution = $_GET['resolution'] ?? 'high';
                    $this->SendDebug(__FUNCTION__, 'option: event_id=' . $event_id . ', resolution=' . $resolution, 0);
                    if ($event_id == '') {
                        $err = 'event_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', event_id=' . $event_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $event = $this->SearchEvent($event_id);
                    if (isset($event['video_status']) && $event['video_status'] == 'recording') {
                        $url = $this->EventType2Icon($event['video_status'], true);
                    } else {
                        $url = $this->GetVideoUrl4Event($event_id, $resolution, $preferLocal);
                        if ($event != false && isset($event['subevents'])) {
                            $subevents = $event['subevents'];
                            foreach ($subevents as $subevent) {
                                $alternate_url = $this->GetSnapshotUrl4Subevent($subevent['id'], $preferLocal);
                                if ($alternate_url != false) {
                                    break;
                                }
                            }
                        }
                    }
                }
                break;
            case 'snapshot':
                if (isset($_GET['live'])) {
                    $this->SendDebug(__FUNCTION__, 'option: live', 0);
                    $url = $this->GetLiveSnapshotUrl($preferLocal);
                }
                $path = '';
                if (isset($_GET['subevent_id'])) {
                    $subevent_id = $_GET['subevent_id'];
                    $this->SendDebug(__FUNCTION__, 'option: subevent_id=' . $subevent_id, 0);
                    if ($subevent_id == '') {
                        $err = 'subevent_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', subevent_id=' . $subevent_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetSnapshotUrl4Subevent($subevent_id, $preferLocal);
                    $path = $this->GetSnapshotFilename4Subevent($subevent_id);
                }
                if (isset($_GET['event_id'])) {
                    $event_id = $_GET['event_id'];
                    $this->SendDebug(__FUNCTION__, 'option: event_id=' . $event_id, 0);
                    if ($event_id == '') {
                        $err = 'event_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', event_id=' . $event_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetSnapshotUrl4Event($event_id, $preferLocal);
                    $path = $this->GetSnapshotFilename4Event($event_id);
                }
                if (isset($_GET['notification_id'])) {
                    $notification_id = $_GET['notification_id'];
                    $this->SendDebug(__FUNCTION__, 'option: notification_id=' . $notification_id, 0);
                    if ($notification_id == '') {
                        $err = 'notification_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', notification_id=' . $notification_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetSnapshotUrl4Notification($notification_id, $preferLocal);
                    $path = $this->GetSnapshotFilename4Notification($notification_id);
                }
                if (isset($_GET['content'])) {
                    if ($path != false) {
                        header('Content-Type: image/jpeg');
                        readfile($path);
                    }
                    return;
                }
                break;
            case 'vignette':
                $path = '';
                if (isset($_GET['subevent_id'])) {
                    $subevent_id = $_GET['subevent_id'];
                    $this->SendDebug(__FUNCTION__, 'option: subevent_id=' . $subevent_id, 0);
                    if ($subevent_id == '') {
                        $err = 'subevent_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', subevent_id=' . $subevent_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetVignetteUrl4Subevent($subevent_id, $preferLocal);
                    $path = $this->GetVignetteFilename4Subevent($subevent_id);
                }
                if (isset($_GET['event_id'])) {
                    $event_id = $_GET['event_id'];
                    $this->SendDebug(__FUNCTION__, 'option: event_id=' . $event_id, 0);
                    if ($event_id == '') {
                        $err = 'event_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', event_id=' . $event_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetVignetteUrl4Event($event_id, $preferLocal);
                    $path = $this->GetVignetteFilename4Event($event_id);
                }
                if (isset($_GET['notification_id'])) {
                    $notification_id = $_GET['notification_id'];
                    $this->SendDebug(__FUNCTION__, 'option: notification_id=' . $notification_id, 0);
                    if ($notification_id == '') {
                        $err = 'notification_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', notification_id=' . $notification_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetVignetteUrl4Notification($notification_id, $preferLocal);
                    $path = $this->GetVignetteFilename4Notification($notification_id);
                }
                if (isset($_GET['content'])) {
                    if ($path != false) {
                        header('Content-Type: image/jpeg');
                        readfile($path);
                    }
                    return;
                }
                break;
            case 'timelaps':
                if (isset($_GET['date'])) {
                    $date = strtotime($_GET['date']);
                    if ($date == 0) {
                        $err = 'malformed date-argument';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', date=' . $_GET['date'] . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                } else {
                    $date = time() - (24 * 60 * 60);
                }
                $this->SendDebug(__FUNCTION__, 'option: date=' . date('d.m.Y', $date), 0);
                $url = $this->GetTimelapseUrl($date, $preferLocal);
                break;
            case 'script':
                if (IPS_ScriptExists($webhook_script) == false) {
                    $err = 'no custom-script not found';
                    $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', webhook_script=' . $webhook_script . ' => ' . $err, 0);
                    http_response_code(404);
                    die($err);
                }
                $this->SendDebug(__FUNCTION__, 'webhook_script=' . IPS_GetName($webhook_script), 0);
                $this->SendDebug(__FUNCTION__, 'opts=' . $this->MaskDebug($opts), 0);
                $html = IPS_RunScriptWaitEx($webhook_script, $opts);
                break;
            case 'person':
            case 'face':
                if (isset($_GET['person_id'])) {
                    $person_id = $_GET['person_id'];
                    $this->SendDebug(__FUNCTION__, 'option: person_id=' . $person_id, 0);
                    if ($person_id == '') {
                        $err = 'person_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', person_id=' . $person_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetPersonUrl($person_id, $preferLocal);
                    $path = $this->GetImageCachePath('person-' . $person_id);
                }
                if (isset($_GET['face_id'])) {
                    $face_id = $_GET['face_id'];
                    $this->SendDebug(__FUNCTION__, 'option: face_id=' . $face_id, 0);
                    if ($face_id == '') {
                        $err = 'face_id missing';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', face_id=' . $face_id . ' => ' . $err, 0);
                        http_response_code(404);
                        die($err);
                    }
                    $url = $this->GetFaceUrl($face_id, $preferLocal);
                    $path = $this->GetImageCachePath('face-' . $face_id);
                }
                if (isset($_GET['person_id']) == false && isset($_GET['face_id']) == false) {
                    $err = 'person_id or face_id missing';
                    $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ' => ' . $err, 0);
                    http_response_code(404);
                    die($err);
                }
                if (isset($_GET['content'])) {
                    if (file_exists($path)) {
                        header('Content-Type: image/jpeg');
                        readfile($path);
                    }
                    return;
                }
                break;
            default:
                break;
        }
        switch ($command) {
            case 'video':
            case 'snapshot':
            case 'vignette':
            case 'timelaps':
                $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url . ', alternate_url=' . $alternate_url), 0);
                switch ($mode) {
                    case 'url':
                        $html = $url;
                        break;
                    case 'custom':
                        if (IPS_ScriptExists($webhook_script) == false) {
                            $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', mode=' . $mode . ', webhook_script=' . $webhook_script, 0);
                            http_response_code(404);
                            die('no custom-script not found!');
                        }
                        $opts['url'] = $url;
                        if ($alternate_url != false) {
                            $opts['alternate_url'] = $alternate_url;
                        }
                        $this->SendDebug(__FUNCTION__, 'webhook_script=' . IPS_GetName($webhook_script), 0);
                        $this->SendDebug(__FUNCTION__, 'opts=' . $this->MaskDebug($opts), 0);
                        $html = IPS_RunScriptWaitEx($webhook_script, $opts);
                        break;
                    case 'html':
                        if ($url == false) {
                            $err = 'result-mode "html" without valid url';
                            $this->SendDebug(__FUNCTION__, $this->MaskDebug('fatal: command=' . $command . ', mode=' . $mode . ', url=' . $url . ' => ' . $err), 0);
                            http_response_code(404);
                            die($err);
                        }
                        $html = $this->buildHtml($url);
                        break;
                    default:
                        $err = 'unknown result-mode "' . $mode . '"';
                        $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ', mode=' . $mode . ' => ' . $err, 0);
                        http_response_code(400);
                        die($err);
                }
                $this->SendDebug(__FUNCTION__, $this->MaskDebug('html=' . $html), 0);
                echo $html;
                break;
            case 'script':
            case 'person':
            case 'face':
                break;
            default:
                if ($command == '') {
                    $err = 'missing command';
                    $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ' => ' . $err, 0);
                    http_response_code(404);
                    die($err);
                }
                $err = 'unknown command';
                $this->SendDebug(__FUNCTION__, 'fatal: command=' . $command . ' => ' . $err, 0);
                http_response_code(404);
                die($err);
                break;
        }
    }

    public function LoadTimelapse(): bool
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $path = $this->ReadPropertyString('timelapse_path');
        if ($path == '') {
            $this->SendDebug(__FUNCTION__, 'no path', 0);
            return false;
        }

        $url = $this->determineUrl();
        if ($url == false) {
            $err = 'no url available';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
            return false;
        }

        $url .= '/command/dl/timelapse';
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);

        $path = $this->GetUserDir(true) . $path;
        if (substr($path, -1) != DIRECTORY_SEPARATOR) {
            $path .= DIRECTORY_SEPARATOR;
        }

        if (!file_exists($path)) {
            if (!mkdir($path, 0777, true)) {
                $this->SendDebug(__FUNCTION__, 'unable to create directory ' . $path, 0);
                return false;
            }
        }

        $refdate = time() - (24 * 60 * 60);
        $y = date('Y', $refdate);
        $m = date('m', $refdate);
        $d = date('d', $refdate);

        $product_id = $this->ReadPropertyString('product_id');
        $id = str_replace(':', '', $product_id);

        $basename = $path . $y . '-' . $m . '-' . $d . '_timelapse_' . $id;
        $tmpfile = $basename . '.tmp';

        $fp = fopen($tmpfile, 'w');
        if ($fp == false) {
            $this->SendDebug(__FUNCTION__, 'unabloe to open file "' . $tmpfile . '"', 0);
            return false;
        }

        $time_start = microtime(true);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        curl_setopt($ch, CURLOPT_FILE, $fp);
        $cdata = curl_exec($ch);
        $cerrno = curl_errno($ch);
        $cerror = $cerrno ? curl_error($ch) : '';
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
        $this->SendDebug(__FUNCTION__, '    cdata=' . $cdata, 0);

        $ok = true;
        if (fclose($fp) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to close file', 0);
            return false;
        }

        clearstatcache(true, $tmpfile);
        $tmpsize = @filesize($tmpfile);
        if ($cerrno || $httpcode != 200 || $tmpsize == false) {
            if ($cerrno == 0 && $httpcode == 200) {
                $this->SendDebug(__FUNCTION__, 'got empty file => discarded', 0);
            }
            if (unlink($tmpfile) == false) {
                $this->SendDebug(__FUNCTION__, 'unable to delete file "' . $tmpfile . '"', 0);
            }
            return false;
        }

        $filename = $basename . '.mp4';
        if (file_exists($filename) && unlink($filename) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to delete file "' . $filename . '"', 0);
            return false;
        }
        if (rename($tmpfile, $filename) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to rename file "' . $tmpfile . '" to "' . $filename . '"', 0);
            return false;
        }
        $stat = stat($filename);
        if ($stat == false) {
            $this->SendDebug(__FUNCTION__, 'unable to stat file "' . $filename . '"', 0);
            return false;
        }

        $size = floor($stat['size'] / (1024 * 1024) * 10) / 10;
        $this->SendDebug(__FUNCTION__, 'filename=' . $filename . ', size=' . $size . 'MB', 0);

        return true;
    }

    public function GetTimelapseFilename(int $refdate): false|string
    {
        $path = $this->ReadPropertyString('timelapse_path');
        if ($path == '') {
            $this->SendDebug(__FUNCTION__, 'no path', 0);
            return false;
        }

        $path = $this->GetUserDir(true) . $path;
        if (substr($path, -1) != DIRECTORY_SEPARATOR) {
            $path .= DIRECTORY_SEPARATOR;
        }

        if ($refdate == 0) {
            $refdate = time();
        }

        $y = date('Y', $refdate);
        $m = date('m', $refdate);
        $d = date('d', $refdate);

        $product_id = $this->ReadPropertyString('product_id');
        $id = str_replace(':', '', $product_id);

        $filename = $path . $y . '-' . $m . '-' . $d . '_timelapse_' . $id . '.mp4';
        $exists = file_exists($filename);

        $this->SendDebug(__FUNCTION__, 'filename=' . $filename . ' => ' . $this->bool2str($exists), 0);
        return $exists ? $filename : false;
    }

    public function GetTimelapseUrl(int $refdate, bool $preferLocal): false|int|float|array|string|null
    {
        global $_SERVER;

        if (!isset($_SERVER['HTTP_USER_AGENT']) || !isset($_SERVER['HTTP_HOST'])) {
            $this->SendDebug(__FUNCTION__, 'function can\'t be call without "_SERVER"-enviroment', 0);
            return false;
        }

        $url = false;
        $filename = $this->GetTimelapseFilename($refdate);
        if ($filename != false) {
            $path = $this->GetUserDir(true);
            if ($path == substr($filename, 0, strlen($path))) {
                $path = DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . substr($filename, strlen($path));
                if ($preferLocal) {
                    $url = $this->GetLocalServerUrl();
                }
                if ($url == false) {
                    $url = $this->GetServerUrl();
                }
                if ($url == false && isset($_SERVER['HTTP_HOST'])) {
                    $url = isset($_SERVER['HTTPS']) && !empty($_SERVER['HTTPS']) ? 'https' : 'http';
                    $url .= '://' . $_SERVER['HTTP_HOST'];
                }
                if ($url != false) {
                    $url .= $path;
                }
            }
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
        return $url;
    }

    public function CleanupVideoPath()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $path = $this->ReadPropertyString('ftp_path');
        $max_age = $this->ReadPropertyInteger('ftp_max_age');

        if ($path == '' || $max_age < 1) {
            $this->SendDebug(__FUNCTION__, 'no path or no max_age', 0);
            return false;
        }

        $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID), KL_NOTIFY);
        $this->cleanupPath($path, $max_age, false);
    }

    public function CleanupTimelapsePath()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $path = $this->ReadPropertyString('timelapse_path');
        $max_age = $this->ReadPropertyInteger('timelapse_max_age');

        if ($path == '' || $max_age < 1) {
            $this->SendDebug(__FUNCTION__, 'no path or no max_age', 0);
            return false;
        }

        $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID), KL_NOTIFY);
        $this->cleanupPath($path, $max_age, false);
    }

    private function doLoadTimelapse(): void
    {
        $semaphoreID = __CLASS__ . '_' . __FUNCTION__;
        $semaphoreTM = 5 * 60 * 1000; // der Abruf des 'Timelapse' dauert 1-2 min

        $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID), KL_NOTIFY);
        if (IPS_SemaphoreEnter($semaphoreID, $semaphoreTM)) {
            $this->LoadTimelapse();
            IPS_SemaphoreLeave($semaphoreID);
        } else {
            $this->SendDebug(__FUNCTION__, 'sempahore ' . $semaphoreID . ' is not accessable', 0);
            $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID) . ': sempahore ' . $semaphoreID . ' is not accessable', KL_WARNING);
        }
        $this->SetTimer();
    }

    private function doCleanupPath()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $semaphoreID = __CLASS__ . '_' . __FUNCTION__;
        $semaphoreTM = 500;

        $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID), KL_NOTIFY);
        if (IPS_SemaphoreEnter($semaphoreID, $semaphoreTM)) {
            $this->CleanupVideoPath();
            IPS_SemaphoreLeave($semaphoreID);
        } else {
            $this->SendDebug(__FUNCTION__, 'sempahore ' . $semaphoreID . ' is not accessable', 0);
            $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID) . ': sempahore ' . $semaphoreID . ' is not accessable', KL_WARNING);
        }

        if (IPS_SemaphoreEnter($semaphoreID, $semaphoreTM)) {
            $this->CleanupTimelapsePath();
            IPS_SemaphoreLeave($semaphoreID);
        } else {
            $this->SendDebug(__FUNCTION__, 'sempahore ' . $semaphoreID . ' is not accessable', 0);
            $this->LogMessage(__FUNCTION__ . '/' . IPS_GetName($this->InstanceID) . ': sempahore ' . $semaphoreID . ' is not accessable', KL_WARNING);
        }

        $this->CleanupImages();

        $this->SetTimer();
    }

    private function doMotionRelease(): void
    {
        $with_motion_detection = $this->ReadPropertyBoolean('with_motion_detection');
        if ($with_motion_detection) {
            $this->SetValue('MotionType', self::$MOTION_TYPE_NONE);
        }
        $this->MaintainTimer('MotionRelease', 0);
    }

    private function doDoorbellRelease(): void
    {
        $with_doorbell_detection = $this->ReadPropertyBoolean('with_doorbell_detection');
        if ($with_doorbell_detection) {
            $this->SetValue('Doorbell', self::$DOORBELL_TYPE_NONE);
        }
        $this->MaintainTimer('DoorbellRelease', 0);
    }

    private function cleanupPath($path, $max_age, $verbose)
    {
        if ($path == '' || $max_age < 1) {
            $this->SendDebug(__FUNCTION__, 'no path or no max_age', 0);
            return false;
        }

        $dt = new DateTime(date('d.m.Y 00:00:00', time()));
        $now = (int) $dt->format('U');

        $path = $this->GetUserDir(true) . $path;
        $this->SendDebug(__FUNCTION__, 'cleanup path ' . $path, 0);

        // z. B. wenn das Verzeichnis (noch) nicht existiert oder nicht gemountet ist
        if (is_dir($path) == false) {
            $err = 'path ' . $path . ' is not accessible';
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_WARNING);
            return false;
        }

        $age = $max_age * 24 * 60 * 60;
        $this->SendDebug(__FUNCTION__, '* cleanup files', 0);

        $n_files_total = 0;
        $n_files_deleted = 0;
        $n_dirs_total = 0;
        $n_dirs_deleted = 0;
        try {
            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            $objects = new RecursiveIteratorIterator($directory, RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($objects as $object) {
                $isFile = $object->isFile();
                if (!$isFile) {
                    continue;
                }
                $pathname = $object->getPathname();
                $a = $now - filemtime($pathname);
                $too_young = ($a < $age);
                $n_files_total++;
                if (!$verbose && $too_young) {
                    continue;
                }
                $this->SendDebug(__FUNCTION__, '  name=' . $object->getPathname() . ', age=' . floor(($a / 86400)) . ' => ' . ($too_young ? 'skip' : 'delete'), 0);
                if ($too_young) {
                    continue;
                }
                $n_files_deleted++;
                if (!unlink($pathname)) {
                    $err = 'unable to delete file ' . $pathname;
                    $this->SendDebug(__FUNCTION__, $err, 0);
                    $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                }
            }
            $this->SendDebug(__FUNCTION__, '* cleanup dirs', 0);
            $directory = new RecursiveDirectoryIterator($path);
            $objects = new RecursiveIteratorIterator($directory, RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($objects as $object) {
                $pathname = $object->getPathname();
                $basename = basename($pathname);
                if ($basename == '.' || $basename == '..') {
                    continue;
                }
                $isDir = $object->isDir();
                if (!$isDir) {
                    continue;
                }
                $n_dirs_total++;

                $filenames = scandir($pathname);
                $n_child = count($filenames) - 2; // not only '.' and '..'

                if (!$verbose && $n_child > 0) {
                    continue;
                }
                $this->SendDebug(__FUNCTION__, '  name=' . $pathname . ', childs=' . $n_child . ' => ' . ($n_child > 0 ? 'skip' : 'delete'), 0);
                if ($n_child > 0) {
                    continue;
                }
                $n_dirs_deleted++;
                if (!rmdir($pathname)) {
                    $err = 'unable to delete directory ' . $pathname;
                    $this->SendDebug(__FUNCTION__, $err, 0);
                    $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_NOTIFY);
                }
            }
        } catch (UnexpectedValueException $e) {
            // z. B. wenn das Verzeichnis während der Bereinigung nicht mehr erreichbar ist
            $err = 'path ' . $path . ': ' . $e->getMessage();
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->LogMessage(__FUNCTION__ . ': ' . $err, KL_WARNING);
            return false;
        }
        $msg = 'files deleted=' . $n_files_deleted . '/' . $n_files_total . ', dirs deleted=' . $n_dirs_deleted . '/' . $n_dirs_total;
        $this->SendDebug(__FUNCTION__, $msg, 0);
        $this->LogMessage(__FUNCTION__ . ': path=' . $path . ', ' . $msg, KL_MESSAGE);
    }

    public function GetLocalServerUrl()
    {
        $ipsIP = $this->ReadPropertyString('ipsIP');
        $ipsPort = $this->ReadPropertyInteger('ipsPort');

        $url = 'https://' . ($ipsIP != '' ? $ipsIP : gethostbyname(gethostname())) . ':' . $ipsPort;
        return $url;
    }

    public function GetServerUrl()
    {
        $url = $this->GetConnectUrl();
        if ($url == false) {
            $url = $this->GetLocalServerUrl();
        }
        return $url;
    }

    // Event-Typ
    private function event_type2icon($val): false|string
    {
        $val2icon = [
            'human'           => 'human.png',
            'animal'          => 'animal.png',
            'vehicle'         => 'car.png',
            'movement'        => 'movements.png',
            'person'          => 'human.png',
            'on'              => 'on_icon.png',
            'off'             => 'off_icon.png',
            'alarm_started'   => 'alarm_started.png',
            'home_away'       => 'home_away.png',
            'light_mode'      => 'light.png',
            'boot'            => 'boot_icon.png',
            'connection'      => 'connection_icon.png',
            'disconnection'   => 'disconnection_icon.png',
            'sd_ok'           => 'sd_ok_icon.png',
            'sd_nok'          => 'sd_nok_icon.png',
            'ftp_ok'          => 'ftp_ok_icon.png',
            'ftp_nok'         => 'ftp_nok_icon.png',
            'update_dl_start' => 'dl_start.png',
            'update_dl_fail'  => 'dl_fail.png',
            'start_update'    => 'start_update_icon.png',
            'end_update'      => 'end_update_icon.png',
            'siren_sounding'  => 'sounding.png',
            'siren_stopped'   => 'stopped.png',
            'recording'       => 'record.png',
        ];

        if (isset($val2icon[$val])) {
            $img = $val2icon[$val];
        } else {
            $img = false;
        }
        // $this->SendDebug(__FUNCTION__, 'val=' . $val . ', img=' . $img, 0);
        return $img;
    }

    private function event_type2text($val)
    {
        $val2txt = [
            'human'           => 'Human',
            'animal'          => 'Animal',
            'vehicle'         => 'Vehicle',
            'movement'        => 'Movement',
            'person'          => 'Person',
            'on'              => 'Monitoring enabled',
            'off'             => 'Monitoring disabled',
            'alarm_started'   => 'Alarm detected',
            'person_away'     => 'Person has left the house',
            'light_mode'      => 'Light',
            'boot'            => 'Camera is booting',
            'connection'      => 'Camera connected',
            'disconnection'   => 'Camera disconnected',
            'sd_ok'           => 'SD-Card ok',
            'sd_nok'          => 'SD-Card not ok',
            'ftp_ok'          => 'FTP successful',
            'ftp_nok'         => 'FTP failed',
            'update_dl_start' => 'Update downloading',
            'update_dl_fail'  => 'Update download failed',
            'start_update'    => 'Update startet',
            'end_update'      => 'Update finished',
            'siren_sounding'  => 'Siren on',
            'siren_stopped'   => 'Siren off',
        ];

        if (isset($val2txt[$val])) {
            $txt = $this->Translate($val2txt[$val]);
        } else {
            $txt = '';
        }
        // $this->SendDebug(__FUNCTION__, 'val=' . $val . ', txt=' . $txt, 0);
        return $txt;
    }

    private function map_camera_status($status)
    {
        switch ($status) {
            case 'off':
                $val = self::$CAMERA_STATUS_OFF;
                break;
            case 'on':
                $val = self::$CAMERA_STATUS_ON;
                break;
            case 'disconnected':
                $val = self::$CAMERA_STATUS_DISCONNECTED;
                break;
            default:
                $e = 'unknown state "' . $status . '"';
                $this->SendDebug(__FUNCTION__, $e, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $e, KL_NOTIFY);
                $val = self::$CAMERA_STATUS_UNDEFINED;
                break;
        }

        return $val;
    }

    private function map_lightmode_status($status)
    {
        switch ($status) {
            case 'off':
                $val = self::$LIGHT_STATUS_OFF;
                break;
            case 'on':
                $val = self::$LIGHT_STATUS_ON;
                break;
            case 'auto':
                $val = self::$LIGHT_STATUS_AUTO;
                break;
            default:
                $e = 'unknown state "' . $status . '"';
                $this->SendDebug(__FUNCTION__, $e, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $e, KL_NOTIFY);
                $val = self::$LIGHT_STATUS_UNDEFINED;
                break;
        }

        return $val;
    }

    private function map_siren_status($status)
    {
        switch ($status) {
            case 'no_sound':
                $val = self::$SIREN_STATUS_OFF;
                break;
            case 'sound':
            case 'now_news':
            case 'warning':
            case 'playing_record_0':
            case 'playing_record_1':
            case 'playing_record_2':
            case 'playing_record_3':
                $val = self::$SIREN_STATUS_ON;
                break;
            default:
                $e = 'unknown state "' . $status . '"';
                $this->SendDebug(__FUNCTION__, $e, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $e, KL_NOTIFY);
                $val = self::$SIREN_STATUS_UNDEFINED;
                break;
        }

        return $val;
    }

    private function map_sd_status($status)
    {
        switch ($status) {
            case 0: // "unknown",
            case 1: // "missing card",
            case 2: // "card inserted",
            case 3: // "card formatted",
            case 5: // "defective card",
            case 6: // "incompatible speed",
            case 7: // "insufficient space",
            case 'off':
                $val = self::$SDCARD_STATUS_UNUSABLE;
                break;
            case 4: // "working card",
            case 'on':
                $val = self::$SDCARD_STATUS_READY;
                break;
            default:
                $e = 'unknown state "' . $status . '"';
                $this->SendDebug(__FUNCTION__, $e, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $e, KL_NOTIFY);
                $val = self::$SDCARD_STATUS_UNDEFINED;
                break;
        }

        return $val;
    }

    private function map_power_status($status)
    {
        switch ($status) {
            case 0: // "unknown",
            case 1: // "incorrect power adapter",
            case 'off':
                $val = self::$POWER_STATUS_BAD;
                break;
            case 2: // "correct power adapter",
            case 'on':
                $val = self::$POWER_STATUS_GOOD;
                break;
            default:
                $e = 'unknown state "' . $status . '"';
                $this->SendDebug(__FUNCTION__, $e, 0);
                $this->LogMessage(__FUNCTION__ . ': ' . $e, KL_NOTIFY);
                $val = self::$POWER_STATUS_UNDEFINED;
                break;
        }

        return $val;
    }

    // Wifi-Strength
    private function map_wifi_strength($strength)
    {
        if (is_numeric($strength) == false) {
            return false;
        }
        if ($strength <= 56) {
            $val = self::$WIFI_HIGH;
        } elseif ($strength <= 71) {
            $val = self::$WIFI_GOOD;
        } elseif ($strength <= 86) {
            $val = self::$WIFI_AVERAGE;
        } else {
            $val = self::$WIFI_BAD;
        }

        return $val;
    }

    private function wifi_strength2text($strength)
    {
        return $this->CheckVarProfile4Value('NetatmoSecurity.WifiStrength', $strength);
    }

    private function wifi_strength2icon($strength)
    {
        $strength2icon = [
            'wifi_low.png',
            'wifi_medium.png',
            'wifi_high.png',
            'wifi_full.png',
        ];

        if ($strength >= 0 && $strength < count($strength2icon)) {
            $img = $strength2icon[$strength];
        } else {
            $img = '';
        }
        return $img;
    }

    public function EventType2Icon(string $event_type, bool $asPath): false|int|float|array|string|null
    {
        $img = $this->event_type2icon($event_type);
        if ($img != false) {
            $hook = $this->ReadPropertyString('hook');
            $img = $hook . '/imgs/' . $img;
        }
        return $img;
    }

    public function EventType2Text(string $event_type)
    {
        $txt = $this->event_type2text($event_type);
        return $txt;
    }

    public function WifiStrength2Icon(string $wifi_strength, bool $asPath): false|int|float|array|string|null
    {
        $img = $this->wifi_strength2icon($wifi_strength);
        if ($img != false) {
            $hook = $this->ReadPropertyString('hook');
            $img = $hook . '/imgs/' . $img;
        }
        return $img;
    }

    public function WifiStrength2Text(string $wifi_strength)
    {
        $txt = $this->wifi_strength2text($wifi_strength);
        return $txt;
    }

    private function GetImageCacheDir(): false|string
    {
        $path = $this->ReadPropertyString('images_path');
        $dir = $this->GetUserDir(true) . $path;
        if (file_exists($dir) == false) {
            if (mkdir($dir) == false) {
                $this->SendDebug(__FUNCTION__, 'unable to create directory ' . $dir, 0);
                return false;
            }
        } elseif (is_dir($dir) == false) {
            $this->SendDebug(__FUNCTION__, $dir . ' is not a directory', 0);
            return false;
        }
        return $dir;
    }

    private function GetImageCachePath($id): false|string
    {
        $dir = $this->GetImageCacheDir();
        if ($dir == false) {
            return false;
        }
        if ($id == false) {
            return false;
        }
        return $dir . DIRECTORY_SEPARATOR . $id . '.jpg';
    }

    private function GetImageCacheList(): false|array
    {
        $dir = $this->GetImageCacheDir();
        if ($dir == false) {
            return false;
        }
        $files = [];
        $dp = opendir($dir);
        while ($fname = readdir($dp)) {
            if (substr($fname, 0, 1) == '.') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $fname;

            if (is_file($path) == false) {
                continue;
            }

            if (preg_match('/^([^-]*)-([^\.]*)\..*$/', $fname, $r) == false) {
                continue;
            }

            $stat = stat($path);
            $files[] = [
                'id'     => $r[2],
                'prefix' => $r[1],
                'fname'  => $fname,
                'size'   => $stat['size'],
            ];
        }
        closedir($dp);
        return $files;
    }

    private function SaveImage2Cache($id, $url, $tstamp = 0, $force = false)
    {
        if ($url == false) {
            $this->SendDebug(__FUNCTION__, 'id=' . $id . ': url missing', 0);
            return false;
        }

        $semaphoreID = __CLASS__ . '_' . 'images';
        $semaphoreTM = 60 * 1000;

        if (IPS_SemaphoreEnter($semaphoreID, $semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to access sempahore ' . $semaphoreID, 0);
            return false;
        }

        $is_ok = true;

        $fname = $this->GetImageCachePath($id);
        if ($fname == false) {
            $is_ok = false;
        }

        if ($is_ok) {
            if (file_exists($fname) == false || $force) {
                $fp = false;
                if ($is_ok) {
                    $this->SendDebug(__FUNCTION__, $this->MaskDebug('url=' . $url), 0);
                    $time_start = microtime(true);
                    $ctx = stream_context_create(['http' => ['timeout' => self::$image_fetch_timeout]]);
                    $data = @file_get_contents($url, false, $ctx);
                    $duration = round(microtime(true) - $time_start, 2);
                    $httpcode = 0;
                    if ($data == false) {
                        $this->SendDebug(__FUNCTION__, $this->MaskDebug('unable to fetch url ' . $url), 0);
                        $is_ok = false;
                    } else {
                        if (PHP_VERSION_ID >= 80400) {
                            $headers = (array) http_get_last_response_headers();
                        } else {
                            $headers = $http_response_header ?? [];
                        }
                        if (isset($headers[0]) && preg_match('/HTTP\/[0-9\.]+\s+([0-9]*)/', $headers[0], $r)) {
                            $httpcode = $r[1];
                        } else {
                            $this->SendDebug(__FUNCTION__, 'missing http_response_header', 0);
                        }
                        // bei Redirects enthalten die Header mehrere Antworten, der letzte Content-Type zählt
                        $content_type = '';
                        foreach ($headers as $h) {
                            if (preg_match('/^Content-Type:\s*([^;\s]+)/i', $h, $r)) {
                                $content_type = strtolower($r[1]);
                            }
                        }
                        if ($content_type != '' && substr($content_type, 0, 6) != 'image/') {
                            $this->SendDebug(__FUNCTION__, 'unexpected content-type "' . $content_type . '", data=' . substr($data, 0, 200), 0);
                            $is_ok = false;
                        }
                    }
                    $this->SendDebug(__FUNCTION__, ' => httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
                }
                if ($is_ok) {
                    $fp = fopen($fname, 'w');
                    if ($fp == false) {
                        $this->SendDebug(__FUNCTION__, 'unable to create file ' . $fname, 0);
                        $is_ok = false;
                    }
                }
                if ($is_ok) {
                    if (fwrite($fp, $data) == false) {
                        $this->SendDebug(__FUNCTION__, 'unable to write ' . strlen($data) . ' bytes to file ' . $fname, 0);
                        $is_ok = false;
                    }
                }
                if ($is_ok) {
                    if (fclose($fp) == false) {
                        $this->SendDebug(__FUNCTION__, 'unable to close file ' . $fname, 0);
                        $is_ok = false;
                    }
                } else {
                    if ($fp != false) {
                        @fclose($fp);
                    }
                }
                if ($is_ok && $tstamp) {
                    if (touch($fname, $tstamp) == false) {
                        $this->SendDebug(__FUNCTION__, 'unable to set mtime of file ' . $fname, 0);
                        $is_ok = false;
                    }
                }
                if ($is_ok) {
                    $this->SendDebug(__FUNCTION__, 'created file ' . $fname, 0);
                }
            }
        }
        if ($is_ok == false) {
            @unlink($fname);
        }

        IPS_SemaphoreLeave($semaphoreID);
        return $is_ok;
    }

    private function CleanupImages(): bool
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $semaphoreID = __CLASS__ . '_' . 'images';
        $semaphoreTM = 60 * 1000;

        if (IPS_SemaphoreEnter($semaphoreID, $semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to access sempahore ' . $semaphoreID, 0);
            return false;
        }

        $time_start = microtime(true);
        $this->SendDebug(__FUNCTION__, 'START', 0);

        $cache_ids = [];

        // Rücksprache mit NT per Mail am 13.02.2024
        $instIDs = (array) IPS_GetInstanceListByModuleID('{06D589CF-7789-44B1-A0EC-6F51428352E6}'); // NetatmoSecurityCamera
        foreach ($instIDs as $instID) {
            @$mediaID = IPS_GetObjectIDByIdent('Events', $instID);
            if ($mediaID == false) {
                continue;
            }
            $s = base64_decode(IPS_GetMediaContent($mediaID));
            $events = @json_decode($s, true);
            if (is_array($events) == false) {
                $events = [];
            }
            // $this->SendDebug(__FUNCTION__, 'instID=' . $instID . ', events=' . print_r($events, true), 0);

            foreach ($events as $event) {
                if (isset($event['snapshot']['cache'])) {
                    $cache_id = $event['snapshot']['cache'];
                    if (in_array($cache_id, $cache_ids) == false) {
                        $cache_ids[] = $cache_id;
                    }
                }
                if (isset($event['vignette']['cache'])) {
                    $cache_id = $event['vignette']['cache'];
                    if (in_array($cache_id, $cache_ids) == false) {
                        $cache_ids[] = $cache_id;
                    }
                }
                if (isset($event['subevents'])) {
                    $subevents = $event['subevents'];
                    foreach ($subevents as $subevent) {
                        if (isset($subevent['snapshot']['cache'])) {
                            $cache_id = $subevent['snapshot']['cache'];
                            if (in_array($cache_id, $cache_ids) == false) {
                                $cache_ids[] = $cache_id;
                            }
                        }
                        if (isset($subevent['vignette']['cache'])) {
                            $cache_id = $subevent['vignette']['cache'];
                            if (in_array($cache_id, $cache_ids) == false) {
                                $cache_ids[] = $cache_id;
                            }
                        }
                    }
                }
            }

            @$mediaID = IPS_GetObjectIDByIdent('Notifications', $instID);
            if ($mediaID == false) {
                continue;
            }
            $s = base64_decode(IPS_GetMediaContent($mediaID));
            $notifications = @json_decode($s, true);
            if (is_array($notifications) == false) {
                $notifications = [];
            }
            // $this->SendDebug(__FUNCTION__, 'instID=' . $instID . ', notifications=' . print_r($notifications, true), 0);

            foreach ($notifications as $notification) {
                if (isset($notification['snapshot']['cache'])) {
                    $cache_id = $notification['snapshot']['cache'];
                    if (in_array($cache_id, $cache_ids) == false) {
                        $cache_ids[] = $cache_id;
                    }
                }
                if (isset($notification['vignette']['cache'])) {
                    $cache_id = $notification['vignette']['cache'];
                    if (in_array($cache_id, $cache_ids) == false) {
                        $cache_ids[] = $cache_id;
                    }
                }
                if (isset($notification['persons'])) {
                    $persons = $notification['persons'];
                    foreach ($persons as $person) {
                        if (isset($person['face_cache'])) {
                            $cache_id = $person['face_cache'];
                            if (in_array($cache_id, $cache_ids) == false) {
                                $cache_ids[] = $cache_id;
                            }
                        }
                    }
                }
            }
            $this->SendDebug(__FUNCTION__, 'instID=' . $instID . ', events=' . count($events) . ', notifications=' . count($notifications), 0);
        }

        // $this->SendDebug(__FUNCTION__, 'n_cache_ids=' . count($cache_ids) . ', cache_ids=' . print_r($cache_ids, true), 0);
        $this->SendDebug(__FUNCTION__, 'cache_ids=' . count($cache_ids), 0);

        $files = $this->GetImageCacheList();
        $n = 0;
        $i = 0;
        if (is_array($files)) {
            $n = count($files);
            foreach ($files as $file) {
                $i += $file['size'];
            }
        }
        $this->SendDebug(__FUNCTION__, 'before cleanup: ' . $n . ' cached images with total size of ' . (int) ($i / (1024 * 1024)) . ' MB', 0);
        // $this->SendDebug(__FUNCTION__, 'n_files=' . count($files) . ', files=' . print_r($files, true), 0);

        $del_files = [];
        if (is_array($files)) {
            foreach ($files as $file) {
                $prefix = $file['prefix'];
                $fname = $file['fname'];
                switch ($prefix) {
                    case 'snapshot':
                    case 'vignette':
                    case 'face':
                        $found = false;
                        foreach ($cache_ids as $cache_id) {
                            if (($cache_id . '.jpg') == $fname) {
                                // $this->SendDebug(__FUNCTION__, 'cache_id=' . $cache_id . ', fname="' . $fname . '"', 0);
                                $found = true;
                                break;
                            }
                        }
                        if ($found == false) {
                            if (in_array($fname, $del_files) == false) {
                                $del_files[] = $fname;
                            }
                        } else {
                            // $this->SendDebug(__FUNCTION__, 'preserve file "' . $fname . '"', 0);
                        }
                        break;
                    case 'person':
                        break;
                    case '':
                        if (in_array($fname, $del_files) == false) {
                            $del_files[] = $fname;
                        }
                        break;
                    default:
                        break;
                }
            }
        }

        // $this->SendDebug(__FUNCTION__, 'del_files=' . print_r($del_files, true), 0);
        $this->SendDebug(__FUNCTION__, 'del_files=' . count($del_files), 0);

        $dir = $this->GetImageCacheDir();
        foreach ($del_files as $del_file) {
            $fname = $dir . DIRECTORY_SEPARATOR . $del_file;
            if (file_exists($fname)) {
                if (unlink($fname) == false) {
                    $this->SendDebug(__FUNCTION__, 'unable to delete file "' . $fname . '"', 0);
                    IPS_SemaphoreLeave($semaphoreID);
                    return false;
                }
                $this->SendDebug(__FUNCTION__, 'file "' . $fname . '" deleted', 0);
            } else {
                $this->SendDebug(__FUNCTION__, 'missing file "' . $fname . '"', 0);
            }
        }

        $files = $this->GetImageCacheList();
        $n = 0;
        $i = 0;
        if (is_array($files)) {
            $n = count($files);
            foreach ($files as $file) {
                $i += $file['size'];
            }
        }
        $this->SendDebug(__FUNCTION__, 'after cleanup: ' . $n . ' cached images with total size of ' . (int) ($i / (1024 * 1024)) . ' MB', 0);

        $missing4cache_ids = [];
        foreach ($cache_ids as $cache_id) {
            $found = false;
            foreach ($files as $file) {
                $fname = $file['fname'];
                if (($cache_id . '.jpg') == $fname) {
                    $found = true;
                    break;
                }
            }
            if ($found == false) {
                $missing4cache_ids[] = $cache_id;
            }
        }
        if (count($missing4cache_ids) > 0) {
            $this->SendDebug(__FUNCTION__, 'missing files for cache_ids=' . $this->MaskDebug($missing4cache_ids), 0);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, 'END, duration=' . $duration . 's', 0);

        IPS_SemaphoreLeave($semaphoreID);
        return true;
    }
}
