<?php

declare(strict_types=1);

trait NetatmoSecurityLocalLib
{
    public static $IS_NODATA = IS_EBASE + 10;
    public static $IS_UNAUTHORIZED = IS_EBASE + 11;
    public static $IS_FORBIDDEN = IS_EBASE + 12;
    public static $IS_SERVERERROR = IS_EBASE + 13;
    public static $IS_HTTPERROR = IS_EBASE + 14;
    public static $IS_INVALIDDATA = IS_EBASE + 15;
    public static $IS_NOPRODUCT = IS_EBASE + 16;
    public static $IS_PRODUCTMISSING = IS_EBASE + 17;
    public static $IS_NOWEBHOOK = IS_EBASE + 18;
    public static $IS_NOLOGIN = IS_EBASE + 19;

    private function GetFormStatus()
    {
        $formStatus = $this->GetCommonFormStatus();

        $formStatus[] = ['code' => self::$IS_NODATA, 'icon' => 'error', 'caption' => 'Instance is inactive (no data)'];
        $formStatus[] = ['code' => self::$IS_UNAUTHORIZED, 'icon' => 'error', 'caption' => 'Instance is inactive (unauthorized)'];
        $formStatus[] = ['code' => self::$IS_FORBIDDEN, 'icon' => 'error', 'caption' => 'Instance is inactive (forbidden)'];
        $formStatus[] = ['code' => self::$IS_SERVERERROR, 'icon' => 'error', 'caption' => 'Instance is inactive (server error)'];
        $formStatus[] = ['code' => self::$IS_HTTPERROR, 'icon' => 'error', 'caption' => 'Instance is inactive (http error)'];
        $formStatus[] = ['code' => self::$IS_INVALIDDATA, 'icon' => 'error', 'caption' => 'Instance is inactive (invalid data)'];
        $formStatus[] = ['code' => self::$IS_NOPRODUCT, 'icon' => 'error', 'caption' => 'Instance is inactive (no product)'];
        $formStatus[] = ['code' => self::$IS_PRODUCTMISSING, 'icon' => 'error', 'caption' => 'Instance is inactive (product missing)'];
        $formStatus[] = ['code' => self::$IS_NOWEBHOOK, 'icon' => 'error', 'caption' => 'Instance is inactive (webhook not given)'];
        $formStatus[] = ['code' => self::$IS_NOLOGIN, 'icon' => 'error', 'caption' => 'Instance is inactive (not logged in)'];

        return $formStatus;
    }

    public static $STATUS_INVALID = 0;
    public static $STATUS_VALID = 1;
    public static $STATUS_RETRYABLE = 2;

    private function CheckStatus()
    {
        switch ($this->GetStatus()) {
            case IS_ACTIVE:
                $class = self::$STATUS_VALID;
                break;
            case self::$IS_NODATA:
            case self::$IS_UNAUTHORIZED:
            case self::$IS_FORBIDDEN:
            case self::$IS_SERVERERROR:
            case self::$IS_HTTPERROR:
            case self::$IS_INVALIDDATA:
                $class = self::$STATUS_RETRYABLE;
                break;
            default:
                $class = self::$STATUS_INVALID;
                break;
        }

        return $class;
    }

    public static $CONNECTION_UNDEFINED = 0;
    public static $CONNECTION_OAUTH = 1;
    public static $CONNECTION_DEVELOPER = 2;

    public static $WIFI_BAD = 0;
    public static $WIFI_AVERAGE = 1;
    public static $WIFI_GOOD = 2;
    public static $WIFI_HIGH = 3;

    public static $CAMERA_STATUS_UNDEFINED = -1;
    public static $CAMERA_STATUS_OFF = 0;
    public static $CAMERA_STATUS_ON = 1;
    public static $CAMERA_STATUS_DISCONNECTED = 2;

    public static $SIREN_STATUS_UNDEFINED = -1;
    public static $SIREN_STATUS_OFF = 0;
    public static $SIREN_STATUS_ON = 1;

    public static $LIGHT_STATUS_UNDEFINED = -1;
    public static $LIGHT_STATUS_OFF = 0;
    public static $LIGHT_STATUS_ON = 1;
    public static $LIGHT_STATUS_AUTO = 2;

    public static $SDCARD_STATUS_UNDEFINED = -1;
    public static $SDCARD_STATUS_UNUSABLE = 0;
    public static $SDCARD_STATUS_READY = 1;

    public static $POWER_STATUS_UNDEFINED = -1;
    public static $POWER_STATUS_BAD = 0;
    public static $POWER_STATUS_GOOD = 1;

    public static $PRESENCE_ACTION_AWAY = 0;
    public static $PRESENCE_ACTION_HOME = 1;
    public static $PRESENCE_ACTION_ALLAWAY = 2;

    public static $MOTION_TYPE_NONE = 0;
    public static $MOTION_TYPE_MOVEMENT = 1;
    public static $MOTION_TYPE_HUMAN = 2;
    public static $MOTION_TYPE_PERSON = 3;
    public static $MOTION_TYPE_ANIMAL = 4;
    public static $MOTION_TYPE_VEHICLE = 5;

    public static $DOORBELL_TYPE_NONE = 0;
    public static $DOORBELL_TYPE_INCOMING = 1;
    public static $DOORBELL_TYPE_ACCEPTED = 2;
    public static $DOORBELL_TYPE_MISSED = 3;

    // Definition der eigenen Variablenprofile (für CreateVarProfile() bzw. VarProfile2Presentation())
    private function ModuleVarProfile(string $ident): false|array
    {
        switch ($ident) {
            case 'NetatmoSecurity.YesNo':
                $associations = [
                    ['Wert' => false, 'Name' => $this->Translate('no'), 'Farbe' => -1],
                    ['Wert' => true, 'Name' => $this->Translate('yes'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_BOOLEAN,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.CameraStatus':
                $associations = [
                    ['Wert' => self::$CAMERA_STATUS_UNDEFINED, 'Name' => $this->Translate('unknown'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$CAMERA_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$CAMERA_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => -1],
                    ['Wert' => self::$CAMERA_STATUS_DISCONNECTED, 'Name' => $this->Translate('disconnected'), 'Farbe' => 0xEE0000],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.CameraAction':
                $associations = [
                    ['Wert' => self::$CAMERA_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$CAMERA_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.SirenStatus':
                $associations = [
                    ['Wert' => self::$SIREN_STATUS_UNDEFINED, 'Name' => $this->Translate('unknown'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$SIREN_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => -1],
                    ['Wert' => self::$SIREN_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => 0xEE0000],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.SirenAction':
                $associations = [
                    ['Wert' => self::$SIREN_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => -1],
                    ['Wert' => self::$SIREN_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => 0xEE0000],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.LightModeStatus':
                $associations = [
                    ['Wert' => self::$LIGHT_STATUS_UNDEFINED, 'Name' => $this->Translate('unknown'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$LIGHT_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => -1],
                    ['Wert' => self::$LIGHT_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => -1],
                    ['Wert' => self::$LIGHT_STATUS_AUTO, 'Name' => $this->Translate('auto'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.LightAction':
                $associations = [
                    ['Wert' => self::$LIGHT_STATUS_OFF, 'Name' => $this->Translate('off'), 'Farbe' => -1],
                    ['Wert' => self::$LIGHT_STATUS_ON, 'Name' => $this->Translate('on'), 'Farbe' => -1],
                    ['Wert' => self::$LIGHT_STATUS_AUTO, 'Name' => $this->Translate('auto'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.LightIntensity':
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => ' %',
                    'min'          => 0,
                    'max'          => 100,
                    'stepSize'     => 1,
                    'digits'       => 0,
                    'icon'         => '',
                    'associations' => [],
                ];
                break;
            case 'NetatmoSecurity.SDCardStatus':
                $associations = [
                    ['Wert' => self::$SDCARD_STATUS_UNDEFINED, 'Name' => $this->Translate('unknown'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$SDCARD_STATUS_UNUSABLE, 'Name' => $this->Translate('unusable'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$SDCARD_STATUS_READY, 'Name' => $this->Translate('ready'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.PowerStatus':
                $associations = [
                    ['Wert' => self::$POWER_STATUS_UNDEFINED, 'Name' => $this->Translate('unknown'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$POWER_STATUS_BAD, 'Name' => $this->Translate('bad'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$POWER_STATUS_GOOD, 'Name' => $this->Translate('good'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.WifiStrength':
                $associations = [
                    ['Wert' => self::$WIFI_BAD, 'Name' => $this->Translate('bad'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$WIFI_AVERAGE, 'Name' => $this->Translate('average'), 'Farbe' => 0xFFFF00],
                    ['Wert' => self::$WIFI_GOOD, 'Name' => $this->Translate('good'), 'Farbe' => 0x32CD32],
                    ['Wert' => self::$WIFI_HIGH, 'Name' => $this->Translate('high'), 'Farbe' => 0x228B22],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => 'Intensity',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.Presence':
                $associations = [
                    ['Wert' => false, 'Name' => $this->Translate('absent'), 'Farbe' => 0xEE0000],
                    ['Wert' => true, 'Name' => $this->Translate('present'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_BOOLEAN,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.PresenceAction':
                $associations = [
                    ['Wert' => self::$PRESENCE_ACTION_AWAY, 'Name' => $this->Translate('away'), 'Farbe' => -1],
                    ['Wert' => self::$PRESENCE_ACTION_HOME, 'Name' => $this->Translate('home'), 'Farbe' => -1],
                    ['Wert' => self::$PRESENCE_ACTION_ALLAWAY, 'Name' => $this->Translate('all away'), 'Farbe' => -1],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 1,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.MotionType':
                $associations = [
                    ['Wert' => self::$MOTION_TYPE_NONE, 'Name' => $this->Translate('none'), 'Farbe' => -1],
                    ['Wert' => self::$MOTION_TYPE_MOVEMENT, 'Name' => $this->Translate('movement'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$MOTION_TYPE_HUMAN, 'Name' => $this->Translate('person'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$MOTION_TYPE_PERSON, 'Name' => $this->Translate('known person'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$MOTION_TYPE_ANIMAL, 'Name' => $this->Translate('animal'), 'Farbe' => 0xEE0000],
                    ['Wert' => self::$MOTION_TYPE_VEHICLE, 'Name' => $this->Translate('vehicle'), 'Farbe' => 0xEE0000],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            case 'NetatmoSecurity.Doorbell':
                $associations = [
                    ['Wert' => self::$DOORBELL_TYPE_NONE, 'Name' => $this->Translate('none'), 'Farbe' => -1],
                    ['Wert' => self::$DOORBELL_TYPE_INCOMING, 'Name' => $this->Translate('incoming'), 'Farbe' => -1],
                    ['Wert' => self::$DOORBELL_TYPE_ACCEPTED, 'Name' => $this->Translate('accepted'), 'Farbe' => -1],
                    ['Wert' => self::$DOORBELL_TYPE_MISSED, 'Name' => $this->Translate('missed'), 'Farbe' => 0xEE0000],
                ];
                $def = [
                    'varType'      => VARIABLETYPE_INTEGER,
                    'suffix'       => '',
                    'min'          => 0,
                    'max'          => 0,
                    'stepSize'     => 0,
                    'digits'       => 0,
                    'icon'         => '',
                    'associations' => $associations,
                ];
                break;
            default:
                $def = false;
                break;
        }
        return $def;
    }

    // Namen der eigenen (statischen) Variablenprofile
    private function ModuleVarProfileNames(): array
    {
        return [
            'NetatmoSecurity.YesNo',
            'NetatmoSecurity.CameraStatus',
            'NetatmoSecurity.CameraAction',
            'NetatmoSecurity.SirenStatus',
            'NetatmoSecurity.SirenAction',
            'NetatmoSecurity.LightModeStatus',
            'NetatmoSecurity.LightAction',
            'NetatmoSecurity.LightIntensity',
            'NetatmoSecurity.SDCardStatus',
            'NetatmoSecurity.PowerStatus',
            'NetatmoSecurity.WifiStrength',
            'NetatmoSecurity.Presence',
            'NetatmoSecurity.PresenceAction',
            'NetatmoSecurity.MotionType',
            'NetatmoSecurity.Doorbell',
        ];
    }

    private function InstallVarProfiles(bool $reInstall = false): void
    {
        if ($reInstall) {
            $this->SendDebug(__FUNCTION__, 'reInstall=' . $this->bool2str($reInstall), 0);
        }

        $idents = $this->ModuleVarProfileNames();
        foreach ($idents as $ident) {
            $def = $this->ModuleVarProfile($ident);
            $this->CreateVarProfile($ident, $def['varType'], $def['suffix'], $def['min'], $def['max'], $def['stepSize'], $def['digits'], $def['icon'], $def['associations'], $reInstall);
        }
    }

    // Darstellung statt Variablenprofil (aufgerufen von CommonMaintainVariable(), nur wenn Darstellungen gewählt sind)
    private function ModuleMaintainVariable(string $ident, string $profile, bool $withAction)
    {
        $def = $this->ModuleVarProfile($profile);
        if ($def == false) {
            return null;
        }
        return $this->VarProfile2Presentation($def, $withAction);
    }

    private function MaskDebug($data)
    {
        $s = $this->MaskSecrets($data, [], ['code', 'key']);
        if ($this->GetUnmaskSecretsUntil() > 0) {
            return $s;
        }
        // Zugangsschlüssel im Pfad der Kamera-URLs: local_url http://<ip>/<hash>, vpn_url https://…/restricted/<ip>/<hash>/<token>,,
        return preg_replace(['#(?<=/)[0-9a-f]{32}(?![0-9a-zA-Z])#', '#(?<=/)[A-Za-z0-9_+=-]{16,},,#'], ['***', '***,,'], $s);
    }
}
