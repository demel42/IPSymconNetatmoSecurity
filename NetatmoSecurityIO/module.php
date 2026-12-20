<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class NetatmoSecurityIO extends IPSModuleStrict
{
    use NetatmoSecurity\StubsCommonLib;
    use NetatmoSecurityLocalLib;

    private $oauthIdentifer = 'netatmo';

    private static $api_server = 'api.netatmo.com';

    private static $scopes = [
        'read_presence', 'write_presence', 'access_presence', // Outdoor-Kamera
        'read_camera', 'write_camera', 'access_camera', // Indoor-Kamera
        'read_smokedetector', // Rauchmelder
        'read_carbonmonoxidedetector', // CO-Melder
        'read_doorbell', 'access_doorbell', // Türsprechanlage
    ];

    private static $force_renew_config = 24 * 60 * 60;
    private static $force_renew_states = 60 * 60;
    private static $force_renew_events = 60 * 60;

    private static $semaphoreTM = 5 * 1000;

    private $SemaphoreID;
    private $TokenSemaphoreID;

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
        $this->SemaphoreID = __CLASS__ . '_' . $InstanceID;
        // eigener Semaphor für die Erneuerung des Access-Token (dauert ggfs. länger als self::$semaphoreTM)
        $this->TokenSemaphoreID = __CLASS__ . '_' . $InstanceID . '_token';
    }

    private function GetTokenSemaphoreTM()
    {
        $curl_exec_timeout = $this->ReadPropertyInteger('curl_exec_timeout');
        $curl_exec_attempts = $this->ReadPropertyInteger('curl_exec_attempts');
        $curl_exec_delay = $this->ReadPropertyFloat('curl_exec_delay');
        $semaphoreTM = ((($curl_exec_timeout + ceil($curl_exec_delay)) * $curl_exec_attempts) + 1) * 1000;

        return $semaphoreTM;
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        if (defined('GRANT_PASSWORD')) {
            $this->RegisterPropertyString('Netatmo_User', '');
            $this->RegisterPropertyString('Netatmo_Password', '');
        }
        $this->RegisterPropertyString('Netatmo_Client', '');
        $this->RegisterPropertyString('Netatmo_Secret', '');

        $this->RegisterPropertyString('hook', '/hook/NetatmoSecurity');

        $this->RegisterPropertyInteger('UpdateDataInterval', 5);

        $this->RegisterPropertyBoolean('register_webhook', false);
        $this->RegisterPropertyString('webhook_baseurl', '');

        $this->RegisterPropertyInteger('sync_event_count', 30);

        $this->RegisterPropertyInteger('OAuth_Type', self::$CONNECTION_UNDEFINED);

        $this->RegisterPropertyInteger('curl_exec_timeout', 15);
        $this->RegisterPropertyInteger('curl_exec_attempts', 3);
        $this->RegisterPropertyFloat('curl_exec_delay', 1);

        $this->RegisterPropertyBoolean('collectApiCallStats', true);

        $this->RegisterAttributeString('ApiRefreshToken', '');
        $this->RegisterAttributeString('AppRefreshToken', '');

        $this->SetMultiBuffer('LastData', '');

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('UpdateData', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateData", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $this->CommonCleanupHook();
            $this->CommonCleanupOAuth();
        }
        parent::Destroy();
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        switch ($oauth_type) {
            case self::$CONNECTION_UNDEFINED:
                $this->SendDebug(__FUNCTION__, '"connection_type" must be selected', 0);
                $r[] = $this->Translate('Connection type must be set');
                break;
            case self::$CONNECTION_DEVELOPER:
                if (defined('GRANT_PASSWORD')) {
                    $user = $this->ReadPropertyString('Netatmo_User');
                    if ($user == '') {
                        $this->SendDebug(__FUNCTION__, '"Netatmo_User" is needed', 0);
                        $r[] = $this->Translate('Username must be specified');
                    }
                    $password = $this->ReadPropertyString('Netatmo_Password');
                    if ($password == '') {
                        $this->SendDebug(__FUNCTION__, '"Netatmo_Password" is needed', 0);
                        $r[] = $this->Translate('Password must be specified');
                    }
                }
                $client_id = $this->ReadPropertyString('Netatmo_Client');
                if ($client_id == '') {
                    $this->SendDebug(__FUNCTION__, '"Netatmo_Client" is needed', 0);
                    $r[] = $this->Translate('Client-ID must be specified');
                }
                $client_secret = $this->ReadPropertyString('Netatmo_Secret');
                if ($client_secret == '') {
                    $this->SendDebug(__FUNCTION__, '"Netatmo_Secret" is needed', 0);
                    $r[] = $this->Translate('Client-Secret must be specified');
                }
                break;
            case self::$CONNECTION_OAUTH:
                $this->SendDebug(__FUNCTION__, '"oauth_type" ' . $oauth_type . '(OAUTH) is not currently operational', 0);
                $r[] = $this->Translate('Connection type \'via IP-Symcon Connect\' is currently not operational');
                break;
            default:
                break;
        }

        $hook = $this->ReadPropertyString('hook');
        if ($hook != '' && $this->HookIsUsed($hook)) {
            $this->SendDebug(__FUNCTION__, '"hook" is already used', 0);
            $r[] = $this->Translate('Webhook is already in use');
        }

        $register_webhook = $this->ReadPropertyBoolean('register_webhook');
        if ($register_webhook) {
            $webhook_baseurl = $this->ReadPropertyString('webhook_baseurl');
            if ($webhook_baseurl == '') {
                $webhook_baseurl = $this->GetConnectUrl();
                if ($webhook_baseurl == '') {
                    $this->SendDebug(__FUNCTION__, '"webhook_baseurl" is not given', 0);
                    $r[] = $this->Translate('Neither the base URL is specified nor an active connect service is available');
                }
            }
        }

        return $r;
    }

    public function MessageSink(int $tstamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
            if ($oauth_type == self::$CONNECTION_OAUTH) {
                $this->CommonRegisterOAuth($this->oauthIdentifer);
            }
            $hook = $this->ReadPropertyString('hook');
            if ($hook != '') {
                $this->CommonRegisterHook($hook);
            }
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false && $this->CheckStatus() != self::$STATUS_INVALID) {
                // registriert auch den Webhook (neuer Access-Token)
                $this->MaintainTimer('UpdateData', 1000);
            }
        }
        if ($message == IPS_KERNELSHUTDOWN) {
            $register_webhook = $this->ReadPropertyBoolean('register_webhook');
            if ($register_webhook && $this->GetBuffer('ApiAccessToken') != '') {
                $this->LogMessage('drop webhook', KL_NOTIFY);
                $this->DropWebhook();
            }
        }
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->MaintainReferences();

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $vpos = 1000;
        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        $this->MaintainMedia('ApiCallStats', $this->Translate('API call statistics'), MEDIATYPE_DOCUMENT, '.txt', false, $vpos++, $collectApiCallStats);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $this->MaintainStatus(IS_ACTIVE);
        }
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            if ($this->GetConnectUrl() == false) {
                $this->MaintainTimer('UpdateData', 0);
                $this->MaintainStatus(self::$IS_NOSYMCONCONNECT);
                return;
            }
            $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
            if ($refresh_token == '') {
                $this->MaintainStatus(self::$IS_NOLOGIN);
            } else {
                $this->MaintainStatus(IS_ACTIVE);
            }
        }

        if (IPS_GetKernelRunlevel() == KR_READY) {
            if ($oauth_type == self::$CONNECTION_OAUTH) {
                $this->CommonRegisterOAuth($this->oauthIdentifer);
            }
            $hook = $this->ReadPropertyString('hook');
            if ($hook != '') {
                $this->CommonRegisterHook($hook);
            }
            $register_webhook = $this->ReadPropertyBoolean('register_webhook');
            if ($register_webhook) {
                $webhook_baseurl = $this->ReadPropertyString('webhook_baseurl');
                if ($webhook_baseurl == '') {
                    $webhook_baseurl = $this->GetConnectUrl();
                    if ($webhook_baseurl == '') {
                        $this->MaintainTimer('UpdateData', 0);
                        $this->MaintainStatus(self::$IS_NOWEBHOOK);
                        return;
                    }
                }
                $this->AddWebhook();
            } else {
                $this->DropWebhook();
            }
            $this->MaintainTimer('UpdateData', 1000);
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

    public function Login()
    {
        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            $params = [
                'username' => IPS_GetLicensee(),
                'scope'    => implode(' ', self::$scopes),
            ];
            $url = $this->build_url('https://oauth.ipmagic.de/authorize/' . $this->oauthIdentifer, $params);
        }
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $params = [
                'client_id'    => $this->ReadPropertyString('Netatmo_Client'),
                'redirect_uri' => $this->GetOAuthRedirectUri(),
                'scope'        => implode(' ', self::$scopes),
                'state'        => $this->GetOAuthState(),
            ];
            $url = $this->build_url('https://' . self::$api_server . '/oauth2/authorize', $params);
        }
        $this->SendDebug(__FUNCTION__, 'url=' . $url, 0);
        return $url;
    }

    protected function Call4AccessToken($content)
    {
        $curl_exec_timeout = $this->ReadPropertyInteger('curl_exec_timeout');
        $curl_exec_attempts = $this->ReadPropertyInteger('curl_exec_attempts');
        $curl_exec_delay = $this->ReadPropertyFloat('curl_exec_delay');

        $url = 'https://oauth.ipmagic.de/access_token/' . $this->oauthIdentifer;
        $this->SendDebug(__FUNCTION__, 'url=' . $url, 0);
        $this->SendDebug(__FUNCTION__, '    content=' . $this->MaskDebug($content), 0);

        $headerfields = [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];

        $time_start = microtime(true);
        $curl_opts = [
            CURLOPT_URL            => $url,
            CURLOPT_HTTPHEADER     => $this->build_header($headerfields),
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => http_build_query($content),
            CURLOPT_HEADER         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $curl_exec_timeout,
        ];

        $ch = curl_init();
        curl_setopt_array($ch, $curl_opts);

        $statuscode = 0;
        $err = '';
        $jbody = false;

        $attempt = 1;
        $retry = false;
        do {
            $response = curl_exec($ch);
            $cerrno = curl_errno($ch);
            $cerror = $cerrno ? curl_error($ch) : '';
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($cerrno) {
                $this->SendDebug(__FUNCTION__, ' => attempt=' . $attempt . ', got curl-errno ' . $cerrno . ' (' . $cerror . ')', 0);
                IPS_Sleep((int) floor($curl_exec_delay * 1000));
                $retry = true;
            } elseif ($httpcode == 429) {
                $this->SendDebug(__FUNCTION__, ' => attempt=' . $attempt . ', got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')', 0);
                IPS_Sleep((int) floor($curl_exec_delay * 1000));
                $retry = true;
            } else {
                $retry = false;
            }
        } while ($retry && $attempt++ <= $curl_exec_attempts);

        $curl_info = curl_getinfo($ch);
        if (IPS_GetKernelVersion() < 8.5) {
            curl_close($ch);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's, attempts=' . $attempt, 0);

        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } else {
            $header_size = $curl_info['header_size'];
            $head = substr($response, 0, $header_size);
            $body = substr($response, $header_size);

            $this->SendDebug(__FUNCTION__, ' => head=' . $head, 0);
            if ($body == '' || ctype_print($body)) {
                $this->SendDebug(__FUNCTION__, $this->MaskDebug(' => body=' . $body), 0);
            } else {
                $this->SendDebug(__FUNCTION__, ' => body potentially contains binary data, size=' . strlen($body), 0);
            }
        }
        if ($statuscode == 0) {
            if ($httpcode == 401) {
                $statuscode = self::$IS_UNAUTHORIZED;
                $err = 'got http-code ' . $httpcode . ' (unauthorized)';
            } elseif ($httpcode == 403) {
                $statuscode = self::$IS_FORBIDDEN;
                $err = 'got http-code ' . $httpcode . ' (forbidden)';
            } elseif ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (server error)';
            } elseif ($httpcode != 200) {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
            }
        }
        if ($statuscode == 0) {
            if ($body == '') {
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'no data';
            } else {
                $jbody = @json_decode((string) $body, true);
                if ($jbody == false) {
                    $statuscode = self::$IS_NODATA;
                    $err = 'malformed response';
                } elseif (isset($jbody['refresh_token']) == false) {
                    $statuscode = self::$IS_INVALIDDATA;
                    $err = 'malformed response';
                }
            }
        }

        if ($statuscode) {
            $this->LogMessage('url=' . $url . ' => statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, '    statuscode=' . $statuscode . ', err=' . $err, 0);
            $this->MaintainStatus($statuscode);
            return false;
        }
        return $jbody;
    }

    private function FetchRefreshToken($code)
    {
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('code=' . $code), 0);
        $jdata = $this->Call4AccessToken(['code' => $code]);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'got no token', 0);
            $this->SetBuffer('ApiAccessToken', '');
            return false;
        }
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
        $access_token = $jdata['access_token'];
        $expiration = time() + $jdata['expires_in'];
        $refresh_token = $jdata['refresh_token'];
        $this->FetchAccessToken($access_token, $expiration);
        $this->do_AddWebhook($access_token);
        return $refresh_token;
    }

    private function FetchAccessToken($access_token = '', $expiration = 0)
    {
        if ($access_token == '' && $expiration == 0) {
            $data = $this->GetBuffer('ApiAccessToken');
            if ($data != '') {
                $jtoken = json_decode($data, true);
                $access_token = $jtoken['access_token'] ?? '';
                $expiration = $jtoken['expiration'] ?? 0;
                $type = $jtoken['type'] ?? self::$CONNECTION_UNDEFINED;
                if ($type != self::$CONNECTION_OAUTH) {
                    if ($type != self::$CONNECTION_UNDEFINED) {
                        $this->WriteAttributeString('ApiRefreshToken', '');
                        $this->SendDebug(__FUNCTION__, 'connection-type changed', 0);
                    } else {
                        $this->SendDebug(__FUNCTION__, 'connection-type not set', 0);
                    }
                    $access_token = '';
                } elseif ($expiration < time()) {
                    $this->SendDebug(__FUNCTION__, 'access_token expired', 0);
                    $access_token = '';
                }
                if ($access_token != '') {
                    $this->SendDebug(__FUNCTION__, $this->MaskDebug('access_token=' . $access_token . ', valid until ' . date('d.m.y H:i:s', $expiration)), 0);
                    return $access_token;
                }
            } else {
                $this->SendDebug(__FUNCTION__, 'no saved access_token', 0);
            }
            $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('refresh_token=' . $refresh_token), 0);
            if ($refresh_token == '') {
                $this->SendDebug(__FUNCTION__, 'has no refresh_token', 0);
                $this->WriteAttributeString('ApiRefreshToken', '');
                $this->SetBuffer('ApiAccessToken', '');
                $this->MaintainTimer('UpdateData', 0);
                $this->MaintainStatus(self::$IS_NOLOGIN);
                return false;
            }
            $jdata = $this->Call4AccessToken(['refresh_token' => $refresh_token]);
            if ($jdata == false) {
                $this->SendDebug(__FUNCTION__, 'got no access_token', 0);
                $this->SetBuffer('ApiAccessToken', '');
                return false;
            }
            $access_token = $jdata['access_token'];
            $expiration = time() + $jdata['expires_in'];
            if (isset($jdata['refresh_token'])) {
                $refresh_token = $jdata['refresh_token'];
                $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
                $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
            }
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token . ', valid until ' . date('d.m.y H:i:s', $expiration)), 0);
        $jtoken = [
            'access_token' => $access_token,
            'expiration'   => $expiration,
            'type'         => self::$CONNECTION_OAUTH
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));
        return $access_token;
    }

    protected function ProcessOAuthData(): void
    {
        if (!isset($_GET['code'])) {
            $this->SendDebug(__FUNCTION__, 'code missing, _GET=' . $this->MaskDebug($_GET), 0);
            $this->WriteAttributeString('ApiRefreshToken', '');
            $this->SetBuffer('ApiAccessToken', '');
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_NOLOGIN);
            return;
        }
        $refresh_token = $this->FetchRefreshToken($_GET['code']);
        if ($refresh_token === false) {
            $refresh_token = '';
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        if ($this->GetStatus() == self::$IS_NOLOGIN) {
            $this->MaintainTimer('UpdateData', 1000);
            $this->MaintainStatus(IS_ACTIVE);
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Netatmo Security I/O');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_OAUTH || ($oauth_type == self::$CONNECTION_DEVELOPER && $this->GetConnectUrl() !== false)) {
            $formElements[] = [
                'type'    => 'Label',
                'caption' => $this->GetConnectStatusText(),
            ];
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'Select',
            'name'    => 'OAuth_Type',
            'caption' => 'Connection Type',
            'options' => [
                [
                    'caption' => 'Please select a connection type',
                    'value'   => self::$CONNECTION_UNDEFINED
                ],
                [
                    'caption' => 'via IP-Symcon Connect (not operational)',
                    'value'   => self::$CONNECTION_OAUTH
                ],
                [
                    'caption' => 'with Netatmo developer key',
                    'value'   => self::$CONNECTION_DEVELOPER
                ]
            ]
        ];

        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $items = [];
            if (defined('GRANT_PASSWORD')) {
                $items[] = [
                    'type'    => 'Label',
                    'caption' => 'Netatmo-Account from https://my.netatmo.com'
                ];
                $items[] = [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Netatmo_User',
                    'caption' => 'Username'
                ];
                $items[] = [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Netatmo_Password',
                    'caption' => 'Password'
                ];
            }
            $items[] = [
                'type'    => 'Label',
                'caption' => 'Netatmo-Connect from https://dev.netatmo.com'
            ];
            $items[] = [
                'type'    => 'ValidationTextBox',
                'name'    => 'Netatmo_Client',
                'caption' => 'Client ID'
            ];
            $items[] = [
                'type'    => 'ValidationTextBox',
                'width'   => '400px',
                'name'    => 'Netatmo_Secret',
                'caption' => 'Client Secret'
            ];
            if (!defined('GRANT_PASSWORD')) {
                if ($this->GetConnectUrl() == false) {
                    $items[] = [
                        'type'    => 'Label',
                        'caption' => 'Due to the API changes, password-based login with the developer key is no longer possible. Instead, the login must be triggered manually. Alternatively, the refresh token can be entered manually; see expert panel.',
                    ];
                    $items[] = [
                        'type'    => 'ValidationTextBox',
                        'width'   => '600px',
                        'caption' => 'Refresh token',
                        'value'   => $this->ReadAttributeString('ApiRefreshToken'),
                        'enabled' => false,
                    ];
                } else {
                    $captions = [
                        'Due to the API changes, password-based login with the developer key is no longer possible. Instead, the login must be triggered manually.',
                        '',
                        'Push "Login at Netatmo" in the action part of this configuration form.',
                        'At the webpage from Netatmo log in with your Netatmo username and password.',
                        'If the connection was successfull you get the message: "Login was successful". Close the browser window.',
                        'Return to this configuration form.',
                    ];
                    foreach ($captions as $caption) {
                        $items[] = [
                            'type'    => 'Label',
                            'caption' => $caption,
                        ];
                    }
                }
            }
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => $items,
                'caption' => 'Netatmo Access-Details'
            ];
        }
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            $items = [];
            $captions = [
                'Push "Login at Netatmo" in the action part of this configuration form.',
                'At the webpage from Netatmo log in with your Netatmo username and password.',
                'If the connection to IP-Symcon was successfull you get the message: "Netatmo successfully connected!". Close the browser window.',
                'Return to this configuration form.',
            ];
            foreach ($captions as $caption) {
                $items[] = [
                    'type'    => 'Label',
                    'caption' => $caption,
                ];
            }
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => $items,
                'caption' => 'Netatmo Login'
            ];
        }

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'UpdateDataInterval',
                    'caption' => 'Update interval'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'name'    => 'sync_event_count',
                    'caption' => 'Number of events per update'
                ],
            ],
            'caption' => 'Call settings'
        ];

        $items = [
            [
                'type'    => 'Label',
                'caption' => 'Webhook for receive notifications from Netatmo (must be reachable from internet)'
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'register_webhook',
                'caption' => 'Register Webhook'
            ],
            [
                'type'    => 'Label',
                'caption' => $this->Translate('the base-URL will extended with') . ' "' . $this->ReadPropertyString('hook') . '/event"'
            ],
            [
                'type'    => 'ValidationTextBox',
                'name'    => 'webhook_baseurl',
                'caption' => 'Base-URL'
            ],
        ];
        if ($this->GetConnectUrl() != false) {
            $items[] = [
                'type'    => 'Label',
                'caption' => ' ... if not given, the Connect-URL is used'
            ];
        }
        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => $items,
            'caption' => 'Notification settings'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'Label',
                    'caption' => 'Behavior of HTTP requests at the technical level'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 1,
                    'suffix'  => 'Seconds',
                    'name'    => 'curl_exec_timeout',
                    'caption' => 'Timeout of an HTTP call'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'name'    => 'curl_exec_attempts',
                    'caption' => 'Number of attempts after communication failure'
                ],
                [
                    'type'     => 'NumberSpinner',
                    'minimum'  => 0.1,
                    'maximum'  => 60,
                    'digits'   => 1,
                    'suffix'   => 'Seconds',
                    'name'     => 'curl_exec_delay',
                    'caption'  => 'Delay between attempts'
                ],
            ],
            'caption' => 'Communication'
        ];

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

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type != self::$CONNECTION_UNDEFINED) {
            $formActions[] = [
                'type'    => 'Button',
                'caption' => 'Login at Netatmo',
                'onClick' => 'echo "' . $this->Login() . '";',
            ];
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update data',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateData", "");',
        ];

        $items = [];

        $items[] = [
            'type'  => 'RowLayout',
            'items' => [
                [
                    'type'    => 'Button',
                    'caption' => 'Clear cache',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearLastData", implode(",", []));',
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Clear cache (config)',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearLastData", implode(",", ["config"]));',
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Clear cache (states)',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearLastData", implode(",", ["states"]));',
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Clear cache (events)',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearLastData", implode(",", ["events"]));',
                ],
            ],
        ];

        $items[] = [
            'type'  => 'RowLayout',
            'items' => [
                [
                    'type'    => 'Button',
                    'caption' => 'Register Webhook',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "AddWebhook", "");',
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Drop Webhook',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "DropWebhook", "");',
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Show registered webhooks',
                    'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ListWebhooks", "");',
                ],
            ],
        ];

        $items[] = [
            'type'    => 'Button',
            'caption' => 'Clear token',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearToken", "");',
        ];

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            if ($this->GetConnectUrl() == false) {
                $items[] = [
                    'type'     => 'PopupButton',
                    'caption'  => 'Set refresh token',
                    'popup'    => [
                        'caption'  => 'Set refresh token',
                        'items'    => [
                            [
                                'type'    => 'Label',
                                'caption' => 'Generate the refresh token at https://dev.netatmo.com/apps/ for the app you are using. The scopes must be selected according to the default',
                            ],
                            [
                                'type'    => 'Label',
                                'caption' => $this->Translate('Needed scopes') . ': ' . implode(' ', self::$scopes),
                            ],
                            [
                                'type'    => 'ValidationTextBox',
                                'width'   => '600px',
                                'name'    => 'refresh_token',
                                'caption' => 'Refresh token'
                            ],
                        ],
                        'buttons' => [
                            [
                                'caption' => 'Set',
                                'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "SetRefreshToken", $refresh_token);',
                            ],
                        ],
                    ],
                ];
            }
        }

        $items[] = $this->GetInformationFormItem();

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => $items,
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = true;
        switch ($ident) {
            case 'UpdateData':
                $this->UpdateData();
                break;
            case 'ClearLastData':
                $this->ClearLastData(explode(',', $value));
                break;
            case 'AddWebhook':
                $this->AddWebhook();
                break;
            case 'DropWebhook':
                $this->DropWebhook();
                break;
            case 'ListWebhooks':
                $this->ListWebhooks();
                break;
            case 'ClearToken':
                $this->ClearToken();
                break;
            case 'SetRefreshToken':
                $this->SetRefreshToken($value);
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
        switch ($ident) {
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
    }

    private function SetUpdateInterval(): void
    {
        $min = $this->ReadPropertyInteger('UpdateDataInterval');
        $msec = $min > 0 ? $min * 1000 * 60 : 0;
        $this->MaintainTimer('UpdateData', $msec);
    }

    protected function SendData($data, $source)
    {
        $this->SendDebug(__FUNCTION__, 'data=' . $this->MaskDebug($data), 0);
        $this->CommonSendDataToChildren(['DataID' => '{5F947426-53FB-4DD9-A725-F95590CBD97C}', 'Source' => $source, 'Buffer' => $data]);
    }

    public function ForwardData(string $data): string
    {
        return $this->DataFlowEncodeResult($this->ProcessForwardData($data));
    }

    private function ProcessForwardData(string $data): string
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

        $ret = '';
        if (isset($jdata['Function'])) {
            switch ($jdata['Function']) {
                case 'GetLastData':
                    $ret = $this->GetLastData();
                    break;
                case 'ClearLastData':
                    $parts = $jdata['Parts'] ?? [];
                    $ret = $this->ClearLastData($parts);
                    break;
                case 'CmdUrlGet':
                    $url = $jdata['Url'];
                    $ret = $this->SendCommand($url);
                    $this->MaintainTimer('UpdateData', 1000);
                    break;
                case 'CmdUrlGetWithAuth':
                    $url = $jdata['Url'];
                    $url .= '&access_token=' . $this->GetApiAccessToken();
                    $ret = $this->SendCommand($url);
                    $this->MaintainTimer('UpdateData', 1000);
                    break;
                case 'CmdUrlPostWithAuth':
                    $url = $jdata['Url'];
                    $postdata = $jdata['PostData'];
                    $ret = $this->SendCommandWithAuth($url, $postdata);
                    $this->MaintainTimer('UpdateData', 1000);
                    break;
                default:
                    $this->SendDebug(__FUNCTION__, 'unknown function "' . $jdata['Function'] . '"', 0);
                    break;
            }
        } else {
            $this->SendDebug(__FUNCTION__, 'unknown message-structure', 0);
        }

        $this->SendDebug(__FUNCTION__, 'ret=' . $this->MaskDebug($ret), 0);
        return $ret;
    }

    private function GetOAuthRedirectUri()
    {
        return $this->GetConnectUrl() . $this->ReadPropertyString('hook') . '/oauth';
    }

    // ist noch ein gültiger Access-Token vorhanden, ändert ein fehlgeschlagener Login den Status nicht
    // (z.B. ein zweiter, parallel eintreffender Callback durch eine Link-Vorschau des Browsers)
    private function HasValidAccessToken(): bool
    {
        $jtoken = @json_decode((string) $this->GetBuffer('ApiAccessToken'), true);
        $access_token = $jtoken['access_token'] ?? '';
        $expiration = $jtoken['expiration'] ?? 0;
        return $access_token != '' && $expiration > time();
    }

    private function OAuthStep2($data): bool
    {
        if (isset($data['code']) == false) {
            $this->SendDebug(__FUNCTION__, 'item "code" ist missing in data=' . $this->MaskDebug($data), 0);
            if ($this->HasValidAccessToken()) {
                $this->SendDebug(__FUNCTION__, 'valid access_token exists, status unchanged', 0);
            } else {
                $this->MaintainStatus(self::$IS_INVALIDDATA);
                $this->SetMultiBuffer('LastData', '');
            }
            return false;
        }

        $url = 'https://' . self::$api_server . '/oauth2/token';

        $client_id = $this->ReadPropertyString('Netatmo_Client');
        $client_secret = $this->ReadPropertyString('Netatmo_Secret');

        $headerfields = [
            'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8',
        ];
        $postfields = [
            'grant_type'    => 'authorization_code',
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
            'code'          => $data['code'],
            'redirect_uri'  => $this->GetOAuthRedirectUri(),
            'scope'         => implode(' ', self::$scopes),
        ];

        $this->SendDebug(__FUNCTION__, 'postfields=' . $this->MaskDebug($postfields), 0);
        $header = $this->build_header($headerfields);
        $postdata = http_build_query($postfields);

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, $postdata, 'POST', $data, $err);
        if ($statuscode == 0) {
            $params = json_decode($data, true);
            $this->SendDebug(__FUNCTION__, 'params=' . $this->MaskDebug($params), 0);
            if ($params['access_token'] == '') {
                $statuscode = self::$IS_INVALIDDATA;
                $err = "no 'access_token' in response";
            }
        }

        if ($statuscode) {
            $this->SendDebug(__FUNCTION__, $err, 0);
            if ($this->HasValidAccessToken()) {
                // z. B. doppelter Callback: der Code ist bereits eingelöst
                $this->SendDebug(__FUNCTION__, 'valid access_token exists, status unchanged', 0);
            } else {
                $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                $this->MaintainStatus($statuscode);
                $this->SetMultiBuffer('LastData', '');
            }
            return false;
        }

        $access_token = $params['access_token'];
        $expires_in = $params['expires_in'];
        $expiration = time() + $expires_in - 60;
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token . ', valid until ' . date('d.m.y H:i:s', $expiration)), 0);
        $jtoken = [
            'access_token' => $access_token,
            'expiration'   => $expiration,
            'type'         => self::$CONNECTION_DEVELOPER
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));

        if (isset($params['refresh_token'])) {
            $refresh_token = $params['refresh_token'];
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
            $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        }

        $this->MaintainStatus(IS_ACTIVE);
        $this->MaintainTimer('UpdateData', 1000);
        return true;
    }

    // Timer und Aktionen (z.B. UpdateData und AddWebhook beim Start) laufen in eigenen Threads; ohne Sperre würden sie den
    // Token parallel erneuern und Netatmo verwirft den zuerst geholten Access-Token (http-code 403)
    private function GetApiAccessToken($with_webhook = true)
    {
        if (IPS_SemaphoreEnter($this->TokenSemaphoreID, $this->GetTokenSemaphoreTM()) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock semaphore ' . $this->TokenSemaphoreID, 0);
            return false;
        }
        try {
            $old_token = $this->GetBuffer('ApiAccessToken');
            $access_token = $this->do_GetApiAccessToken();
            $renewed = $access_token != false && $this->GetBuffer('ApiAccessToken') != $old_token;
        } finally {
            IPS_SemaphoreLeave($this->TokenSemaphoreID);
        }
        // nach einer Erneuerung (u.a. nach dem Neustart) sicherstellen, dass der Webhook registriert ist
        if ($renewed && $with_webhook) {
            $this->do_AddWebhook($access_token);
        }
        return $access_token;
    }

    private function do_GetApiAccessToken()
    {
        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        switch ($oauth_type) {
            case self::$CONNECTION_OAUTH:
                $access_token = $this->FetchAccessToken();
                break;
            case self::$CONNECTION_DEVELOPER:
                $url = 'https://' . self::$api_server . '/oauth2/token';

                $client_id = $this->ReadPropertyString('Netatmo_Client');
                $client_secret = $this->ReadPropertyString('Netatmo_Secret');

                $jtoken = json_decode($this->GetBuffer('ApiAccessToken'), true);
                $access_token = $jtoken['access_token'] ?? '';
                $expiration = $jtoken['expiration'] ?? 0;
                $type = $jtoken['type'] ?? self::$CONNECTION_UNDEFINED;
                if ($type != self::$CONNECTION_DEVELOPER) {
                    if ($type != self::$CONNECTION_UNDEFINED) {
                        $this->WriteAttributeString('ApiRefreshToken', '');
                        $this->SendDebug(__FUNCTION__, 'connection-type changed', 0);
                    } else {
                        $this->SendDebug(__FUNCTION__, 'connection-type not set', 0);
                    }
                    $access_token = '';
                } elseif ($expiration < time()) {
                    $this->SendDebug(__FUNCTION__, 'access_token expired', 0);
                    $access_token = '';
                }
                if ($access_token != '') {
                    $this->SendDebug(__FUNCTION__, 'old access_token, valid until ' . date('d.m.y H:i:s', $expiration), 0);
                } else {
                    $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
                    if ($refresh_token == '') {
                        if (defined('GRANT_PASSWORD')) {
                            $user = $this->ReadPropertyString('Netatmo_User');
                            $password = $this->ReadPropertyString('Netatmo_Password');
                            $postdata = [
                                'grant_type'    => 'password',
                                'client_id'     => $client_id,
                                'client_secret' => $client_secret,
                                'username'      => $user,
                                'password'      => $password,
                                'scope'         => implode(' ', self::$scopes),
                            ];
                        } else {
                            $this->SendDebug(__FUNCTION__, 'grant_type "password" is not longer supported, set "refresh_token" manually', 0);
                            $this->MaintainStatus(self::$IS_NOLOGIN);
                            return false;
                        }
                    } else {
                        $postdata = [
                            'grant_type'    => 'refresh_token',
                            'client_id'     => $client_id,
                            'client_secret' => $client_secret,
                            'refresh_token' => $refresh_token
                        ];
                    }

                    $data = '';
                    $err = '';
                    $statuscode = $this->do_HttpRequest($url, '', $postdata, 'POST', $data, $err);
                    if ($statuscode == 0) {
                        $params = json_decode($data, true);
                        $this->SendDebug(__FUNCTION__, 'params=' . $this->MaskDebug($params), 0);
                        if ($params['access_token'] == '') {
                            $statuscode = self::$IS_INVALIDDATA;
                            $err = "no 'access_token' in response";
                        }
                    }

                    if ($statuscode) {
                        $this->SendDebug(__FUNCTION__, $err, 0);
                        if ($postdata['grant_type'] == 'refresh_token' && strpos($err, 'invalid_grant') !== false) {
                            // Refresh-Token ungültig (abgelaufen bzw. widerrufen) => erneute Anmeldung erforderlich
                            $this->LogMessage('refresh token is invalid, a new login is required', KL_WARNING);
                            $this->WriteAttributeString('ApiRefreshToken', '');
                            $this->SetBuffer('ApiAccessToken', '');
                            $this->MaintainTimer('UpdateData', 0);
                            $this->MaintainStatus(self::$IS_NOLOGIN);
                            $this->SetMultiBuffer('LastData', '');
                            return false;
                        }
                        $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                        $this->MaintainStatus($statuscode);
                        $this->SetMultiBuffer('LastData', '');
                        return false;
                    }

                    $access_token = $params['access_token'];
                    $expires_in = $params['expires_in'];
                    $expiration = time() + $expires_in - 60;
                    $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token . ', valid until ' . date('d.m.y H:i:s', $expiration)), 0);
                    $jtoken = [
                        'access_token' => $access_token,
                        'expiration'   => $expiration,
                        'type'         => self::$CONNECTION_DEVELOPER
                    ];
                    $this->SetBuffer('ApiAccessToken', json_encode($jtoken));

                    if (isset($params['refresh_token'])) {
                        $refresh_token = $params['refresh_token'];
                        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
                        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
                    }

                    $this->MaintainStatus(IS_ACTIVE);
                }

                break;
            default:
                $access_token = false;
                break;
        }
        return $access_token;
    }

    private function UpdateData()
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            if ($this->GetStatus() == self::$IS_NOLOGIN) {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => pause', 0);
                $this->MaintainTimer('UpdateData', 0);
            } else {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            }
            return;
        }

        $this->SendDebug(__FUNCTION__, '', 0);
        $access_token = $this->GetApiAccessToken();
        if ($access_token == false) {
            if ($this->GetStatus() == self::$IS_NOLOGIN) {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => pause', 0);
                $this->MaintainTimer('UpdateData', 0);
            } else {
                $this->SetUpdateInterval();
            }
            return;
        }

        $sync_event_count = $this->ReadPropertyInteger('sync_event_count');
        // $sync_event_count = 1;

        if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock sempahore ' . $this->SemaphoreID, 0);
            return false;
        }

        $data = $this->GetMultiBuffer('LastData');
        $jdata = @json_decode($data, true);
        if ($jdata === false) {
            $jdata = [];
        }

        $config_renew = $jdata['config_renew'] ?? true;
        if (isset($jdata['config']) == false || $jdata['config'] == [] || $jdata['config'] == ['homes' => []]) {
            $config_renew = true;
        }
        $config_ts = $jdata['config_ts'] ?? 0;
        if ((time() - $config_ts) > self::$force_renew_config) {
            $config_renew = true;
        }
        if ($config_renew) {
            $url = 'https://' . self::$api_server . '/api/homesdata';

            $postdata = [
                'gateway_types' => ['NACamera', 'NOC', 'NDB', 'NSD', 'NCO'],
            ];
            $pdata = json_encode($postdata);

            $header = [
                'Accept: application/json',
                'Authorization: Bearer ' . $access_token,
                'Content-Type: application/json;charset=utf-8',
            ];

            $data = '';
            $err = '';
            $statuscode = $this->do_HttpRequest($url, $header, $pdata, 'POST', $data, $err);
            if ($statuscode == 0) {
                $jconfig = json_decode($data, true);
                $this->SendDebug(__FUNCTION__, 'jconfig=' . $this->MaskDebug($jconfig), 0);
                $status = $jconfig['status'];
                if ($status != 'ok') {
                    $err = 'got status "' . $status . '"';
                    $statuscode = self::$IS_INVALIDDATA;
                }
            }
            if ($statuscode) {
                if ($statuscode == self::$IS_FORBIDDEN) {
                    $err .= ' => 15min pause';
                    $this->MaintainTimer('UpdateData', 15 * 60 * 1000);
                    $this->SetBuffer('ApiAccessToken', '');
                } else {
                    $this->SetUpdateInterval();
                }

                $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                $this->SendDebug(__FUNCTION__, $err, 0);
                $this->SetMultiBuffer('LastData', '');

                $this->MaintainStatus($statuscode);
                IPS_SemaphoreLeave($this->SemaphoreID);
                return;
            }
            $status = $jconfig['status'];
            $time_server = $jconfig['time_server'];
            $jdata_config = $jconfig['body'];
            $config_ts = time();
            $config_renew = false;
            $this->SendDebug(__FUNCTION__, 'new config=' . $this->MaskDebug($jdata_config), 0);
        } else {
            $status = $jdata['status'];
            $time_server = $jdata['time_server'];
            $jdata_config = $jdata['config'];
            $config_ts = $jdata['config_ts'];
            $config_renew = $jdata['config_renew'];
            $this->SendDebug(__FUNCTION__, 'old config=' . $this->MaskDebug($jdata_config), 0);
        }

        $homes = $jdata_config['homes'] ?? [];

        $states_renew = $jdata['states_renew'] ?? true;
        if (isset($jdata['states']) == false || $jdata['states'] == [] || $jdata['states'] == ['homes' => []]) {
            $states_renew = true;
        }
        $states_ts = $jdata['states_ts'] ?? 0;
        if ((time() - $states_ts) > self::$force_renew_states) {
            $states_renew = true;
        }
        if ($states_renew) {
            $states_homes = [];
            foreach ($homes as $home) {
                $params = [
                    'home_id'      => $home['id'],
                    'device_types' => ['NACamera', 'NOC', 'NDB', 'NSD', 'NCO'],
                ];
                $url = $this->build_url('https://' . self::$api_server . '/api/homestatus', $params);

                $header = [
                    'Accept: application/json',
                    'Authorization: Bearer ' . $access_token,
                ];

                $data = '';
                $err = '';
                $statuscode = $this->do_HttpRequest($url, $header, '', 'GET', $data, $err);
                if ($statuscode == 0) {
                    $jstates = @json_decode((string) $data, true);
                    $this->SendDebug(__FUNCTION__, 'jstates=' . $this->MaskDebug($jstates), 0);
                    $api_status = is_array($jstates) ? $this->GetArrayElem($jstates, 'status', '') : '';
                    if ($api_status != 'ok') {
                        $err = 'got status "' . $api_status . '"';
                        $statuscode = self::$IS_INVALIDDATA;
                    }
                }
                if ($statuscode) {
                    if ($statuscode == self::$IS_FORBIDDEN) {
                        $err .= ' => 15min pause';
                        $this->MaintainTimer('UpdateData', 15 * 60 * 1000);
                        $this->SetBuffer('ApiAccessToken', '');
                    } else {
                        $this->SetUpdateInterval();
                    }

                    $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                    $this->SendDebug(__FUNCTION__, $err, 0);
                    $this->SetMultiBuffer('LastData', '');

                    $this->MaintainStatus($statuscode);
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    return;
                }
                $states_home = $this->GetArrayElem($jstates, 'body.home', '');
                if (is_array($states_home)) {
                    $states_homes[] = $states_home;
                } else {
                    $this->SendDebug(__FUNCTION__, 'home_id=' . $home['id'] . ': missing body.home in homestatus', 0);
                }
            }
            $jdata_states = [
                'homes' => $states_homes,
            ];
            $states_ts = time();
            $states_renew = false;
            $this->SendDebug(__FUNCTION__, 'new states=' . $this->MaskDebug($jdata_states), 0);
        } else {
            $jdata_states = $jdata['states'];
            $states_ts = $jdata['states_ts'];
            $states_renew = $jdata['states_renew'];
            $this->SendDebug(__FUNCTION__, 'old states=' . $this->MaskDebug($jdata_states), 0);
        }

        $events_renew = $jdata['events_renew'] ?? true;
        if (isset($jdata['events']) == false || $jdata['events'] == [] || $jdata['events'] == ['homes' => []]) {
            $events_renew = true;
        }
        $events_ts = $jdata['events_ts'] ?? 0;
        if ((time() - $events_ts) > self::$force_renew_events) {
            $events_renew = true;
        }

        if ($events_renew) {
            $events_homes = [];
            foreach ($homes as $home) {
                $params = [
                    'home_id' => $home['id'],
                    'size'    => $sync_event_count
                ];
                $url = $this->build_url('https://' . self::$api_server . '/api/getevents', $params);

                $header = [
                    'Accept: application/json',
                    'Authorization: Bearer ' . $access_token,
                ];

                $data = '';
                $err = '';
                $statuscode = $this->do_HttpRequest($url, $header, '', 'GET', $data, $err);
                if ($statuscode == 0) {
                    $jevents = @json_decode((string) $data, true);
                    $api_status = is_array($jevents) ? $this->GetArrayElem($jevents, 'status', '') : '';
                    if ($api_status != 'ok') {
                        $err = 'got status "' . $api_status . '"';
                        $statuscode = self::$IS_INVALIDDATA;
                    }
                }
                if ($statuscode) {
                    if ($statuscode == self::$IS_FORBIDDEN) {
                        $err .= ' => 15min pause';
                        $this->MaintainTimer('UpdateData', 15 * 60 * 1000);
                        $this->SetBuffer('ApiAccessToken', '');
                    } else {
                        $this->SetUpdateInterval();
                    }

                    $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                    $this->SendDebug(__FUNCTION__, $err, 0);
                    $this->SetMultiBuffer('LastData', '');

                    $this->MaintainStatus($statuscode);
                    IPS_SemaphoreLeave($this->SemaphoreID);
                    return;
                }
                $events_home = $this->GetArrayElem($jevents, 'body.home', '');
                if (is_array($events_home)) {
                    $events_homes[] = $events_home;
                } else {
                    $this->SendDebug(__FUNCTION__, 'home_id=' . $home['id'] . ': missing body.home in getevents', 0);
                }
            }
            $jdata_events = [
                'homes' => $events_homes,
            ];
            $events_ts = time();
            $events_renew = false;
            $this->SendDebug(__FUNCTION__, 'new events=' . $this->MaskDebug($jdata_events), 0);
        } else {
            $jdata_events = $jdata['events'];
            $events_ts = $jdata['events_ts'];
            $events_renew = $jdata['events_renew'];
            $this->SendDebug(__FUNCTION__, 'old events=' . $this->MaskDebug($jdata_events), 0);
        }

        $jdata = [
            'status'       => $status,
            'time_server'  => $time_server,
            'config_ts'    => $config_ts,
            'config_renew' => $config_renew,
            'states_ts'    => $states_ts,
            'states_renew' => $states_renew,
            'events_ts'    => $events_ts,
            'events_renew' => $events_renew,
            'config'       => $jdata_config,
            'states'       => $jdata_states,
            'events'       => $jdata_events,
        ];
        $this->SendDebug(__FUNCTION__, 'new jdata=' . $this->MaskDebug($jdata), 0);
        $data = json_encode($jdata);
        $this->SendData($data, 'QUERY');
        $this->SetMultiBuffer('LastData', $data);

        $this->MaintainStatus(IS_ACTIVE);
        IPS_SemaphoreLeave($this->SemaphoreID);

        $this->SetUpdateInterval();
    }

    /*
    private function CyclicUpdateData()
    {
        $this->ClearLastData(['states', 'events']);
        $this->UpdateData();
    }
     */

    protected function ProcessHookData(): void
    {
        $this->SendDebug(__FUNCTION__, '_SERVER=' . $this->MaskDebug($_SERVER), 0);
        $this->SendDebug(__FUNCTION__, '_GET=' . $this->MaskDebug($_GET), 0);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            http_response_code(404);
            die('Instance is disabled!');
        }

        $root = realpath(__DIR__);
        $uri = $_SERVER['REQUEST_URI'];
        if (substr($uri, -1) == '/') {
            http_response_code(404);
            die('File not found!');
        }
        $hook = $this->ReadPropertyString('hook');
        if ($hook == '') {
            http_response_code(404);
            die('File not found!');
        }
        $path = parse_url($uri, PHP_URL_PATH);
        $func = substr($path, strlen($hook));
        if (substr($func, 0, 1) == '/') {
            $func = substr($func, 1);
        }
        $this->SendDebug(__FUNCTION__, 'func=' . $func, 0);
        if ($func == 'event') {
            $data = file_get_contents('php://input');
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('data="' . $data . '"'), 0);

            $x_netatmo_secret = $_SERVER['HTTP_X_NETATMO_SECRET'] ?? null;

            if (empty($data) || empty($x_netatmo_secret)) {
                $this->SendDebug(__FUNCTION__, 'missing data', 0);
                http_response_code(400);
                die('missing data');
            }

            // Erstelle den HMAC-SHA256-Hash und vergleiche ihn mit dem übermittelten Wert
            $client_secret = $this->ReadPropertyString('Netatmo_Secret');
            $hash = hash_hmac('sha256', $data, $client_secret);
            if (hash_equals($hash, $x_netatmo_secret) == false) {
                $this->SendDebug(__FUNCTION__, 'signature mismatch', 0);
                http_response_code(401); // Unauthorized
                die('bad data');
            }

            $this->SendDebug(__FUNCTION__, 'signature ok', 0);

            $jdata = @json_decode($data, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
            if ($jdata == '') {
                $this->SendDebug(__FUNCTION__, 'malformed data', 0);
                http_response_code(406);
                die('malformed data');
            }

            $this->SetBuffer('LastWebhookData', json_encode(['tstamp' => time(), 'data' => $jdata]));

            $push_type = $this->GetArrayElem($jdata, 'push_type', '');
            $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type, 0);

            switch ($push_type) {
                case 'topology_changed':
                    $this->ClearLastData(['config', 'events']);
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
                    $this->ClearLastData(['states', 'events']);
                    break;
                default:
                    $this->ClearLastData(['events']);
                    break;
            }

            http_response_code(200);
            $this->SendData($data, 'PUSH');

            $this->MaintainTimer('UpdateData', 5000);
            return;
        }
        if ($func == 'oauth') {
            if ($this->CheckOAuthState((string) ($_GET['state'] ?? '')) == false) {
                http_response_code(400);
                echo $this->Translate('Login link is invalid, expired or has already been used - please reload the instance configuration and restart the login');
                return;
            }
            if ($this->OAuthStep2($_GET)) {
                $this->ClearOAuthState();
                // offene Instanz-Konfigurationen neu aufbauen, damit der Login-Button den neuen state enthält
                $this->ReloadForm();
                echo $this->Translate('Login was successful');
            } else {
                echo $this->Translate('Login was not successful');
            }
            return;
        }
        $path = realpath($root . '/' . $func);
        if ($path === false) {
            http_response_code(404);
            die('File not found!');
        }
        if (substr($path, 0, strlen($root)) != $root) {
            http_response_code(403);
            die('Security issue. Cannot leave root folder!');
        }
        header('Content-Type: ' . $this->GetMimeType(pathinfo($path, PATHINFO_EXTENSION)));
        readfile($path);
    }

    private function ClearToken(): void
    {
        $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('clear refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', '');

        $access_token = $this->GetApiAccessToken(false);
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('clear access_token=' . $access_token), 0);
        $this->SetBuffer('ApiAccessToken', '');
    }

    private function SetRefreshToken($refresh_token): void
    {
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('set refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        $jtoken = [
            'access_token' => '',
            'expiration'   => 0,
            'type'         => self::$CONNECTION_DEVELOPER
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));
        if ($this->GetApiAccessToken() != false) {
            $this->MaintainTimer('UpdateData', 1000);
        }
        $this->ReloadForm();
    }

    private function AddWebhook(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $register_webhook = $this->ReadPropertyBoolean('register_webhook');
        if ($register_webhook == false) {
            $this->SendDebug(__FUNCTION__, 'don\'t register webhook', 0);
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            return;
        }

        $this->do_AddWebhook($access_token);
    }

    private function do_AddWebhook($access_token): void
    {
        $register_webhook = $this->ReadPropertyBoolean('register_webhook');
        if ($register_webhook == false) {
            return;
        }

        $webhook_baseurl = $this->ReadPropertyString('webhook_baseurl');
        if ($webhook_baseurl == '') {
            $webhook_baseurl = $this->GetConnectUrl();
            if ($webhook_baseurl == '') {
                $this->SendDebug(__FUNCTION__, 'webhook missing', 0);
                return;
            }
        }
        $hook = $this->ReadPropertyString('hook');
        if ($hook == '') {
            $this->SendDebug(__FUNCTION__, 'hook empty', 0);
            return;
        }
        $webhook_url = $webhook_baseurl . $hook . '/event';

        $postfields = [
            'url' => $webhook_url,
        ];
        $postdata = json_encode($postfields);

        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
        ];

        $url = 'https://' . self::$api_server . '/webhooks/v1';

        $add = true;
        $del = false;

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, '', 'GET', $data, $err);
        $this->SendDebug(__FUNCTION__, 'data=' . $data, 0);
        if ($statuscode == 0) {
            $jdata = @json_decode((string) $data, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
            $status = is_array($jdata) ? ($jdata['status'] ?? '') : '';
            if ($status != 'ok') {
                $err = 'got status "' . $status . '"';
                $statuscode = self::$IS_INVALIDDATA;
            } else {
                foreach ((array) ($jdata['body'] ?? []) as $e) {
                    if (($e['url'] ?? '') == $webhook_url) {
                        $add = false;
                    } else {
                        $del = true;
                    }
                }
            }
        }

        if ($statuscode == 0) {
            if ($del) {
                $data = '';
                $err = '';
                $statuscode = $this->do_HttpRequest($url, $header, '', 'DELETE', $data, $err);
                $this->SendDebug(__FUNCTION__, 'data=' . $data, 0);
                if ($statuscode == 0) {
                    $jdata = @json_decode((string) $data, true);
                    $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
                    $status = is_array($jdata) ? ($jdata['status'] ?? '') : '';
                    if ($status != 'ok') {
                        $err = 'got status "' . $status . '"';
                        $statuscode = self::$IS_INVALIDDATA;
                    } else {
                        // DELETE entfernt alle Webhooks, also auch die eigene URL => neu anlegen
                        $add = true;
                    }
                }
            }
        }

        if ($statuscode == 0) {
            if ($add) {
                $data = '';
                $err = '';
                $statuscode = $this->do_HttpRequest($url, $header, $postdata, 'POST', $data, $err);
                $this->SendDebug(__FUNCTION__, 'data=' . $data, 0);
                if ($statuscode == 0) {
                    $jdata = @json_decode((string) $data, true);
                    $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
                    $status = is_array($jdata) ? ($jdata['status'] ?? '') : '';
                    if ($status != 'ok') {
                        $err = 'got status "' . $status . '"';
                        $statuscode = self::$IS_INVALIDDATA;
                    }
                }
            }
        }

        if ($statuscode) {
            $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->MaintainStatus($statuscode);
            return;
        }

        if ($add) {
            $this->LogMessage('webhook registered: ' . $webhook_url, KL_NOTIFY);
        }

        $this->MaintainStatus(IS_ACTIVE);
    }

    private function ListWebhooks(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $this->PopupMessage($this->GetStatusText());
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            $this->PopupMessage($this->Translate('no access token'));
            return;
        }

        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
        ];

        $url = 'https://' . self::$api_server . '/webhooks/v1';

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, '', 'GET', $data, $err);
        $jdata = @json_decode((string) $data, true);
        if ($statuscode != 0 || is_array($jdata) == false || ($jdata['status'] ?? '') != 'ok') {
            $this->SendDebug(__FUNCTION__, 'statuscode=' . $statuscode . ', err=' . $err, 0);
            $this->PopupMessage($this->Translate('query failed'));
            return;
        }
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);

        $urls = [];
        foreach ((array) ($jdata['body'] ?? []) as $e) {
            $urls[] = is_array($e) ? ($e['url'] ?? json_encode($e)) : (string) $e;
        }
        $msg = $this->Translate('registered webhooks') . ': ' . (count($urls) ? implode(', ', $urls) : '-');

        $s = $this->GetBuffer('LastWebhookData');
        $j = @json_decode((string) $s, true);
        if ($j != false) {
            $msg .= PHP_EOL . PHP_EOL . $this->Translate('last received data') . ' (' . date('d.m.Y H:i:s', (int) ($j['tstamp'] ?? 0)) . '):' . PHP_EOL . json_encode($j['data'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $this->PopupMessage($msg);
    }

    public function DropWebhook(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            return;
        }

        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
        ];

        $url = 'https://' . self::$api_server . '/webhooks/v1';

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, '', 'DELETE', $data, $err);
        $this->SendDebug(__FUNCTION__, 'data=' . $data, 0);
        if ($statuscode == 0) {
            $jdata = @json_decode((string) $data, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
            $status = is_array($jdata) ? ($jdata['status'] ?? '') : '';
            if ($status != 'ok') {
                $err = 'got status "' . $status . '"';
                $statuscode = self::$IS_INVALIDDATA;
            }
        }

        if ($statuscode) {
            $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->MaintainStatus($statuscode);
            return;
        }

        $this->MaintainStatus(IS_ACTIVE);
    }

    private function GetLastData()
    {
        $data = $this->GetMultiBuffer('LastData');
        return $data;
    }

    private function ClearLastData($parts)
    {
        if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock sempahore ' . $this->SemaphoreID, 0);
            return false;
        }

        $data = $this->GetMultiBuffer('LastData');
        $jdata = @json_decode($data, true);
        if ($jdata === false) {
            $jdata = [];
        }

        // leere Angabe (auch [''] aus explode(',', '')) => alle Teile erneuern
        $all_parts = ['config', 'states', 'events'];
        $parts = array_filter((array) $parts, function ($part)
        {
            return $part != '';
        });
        if ($parts == []) {
            $parts = $all_parts;
        }

        foreach ($parts as $part) {
            if (in_array($part, $all_parts)) {
                $jdata[$part . '_renew'] = true;
                $this->SendDebug(__FUNCTION__, 'clear ' . $part, 0);
            }
        }

        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
        $data = json_encode($jdata);
        $this->SetMultiBuffer('LastData', $data);
        IPS_SemaphoreLeave($this->SemaphoreID);
    }

    private function SendCommand($url): false|string
    {
        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, '', '', 'GET', $data, $err);
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('data=' . $data), 0);
        if ($statuscode == 0) {
            $jdata = json_decode($data, true);
            if (isset($jdata['error']['messages'])) {
                $status = 'fail';
                $msg = $jdata['error']['messages'];
            } else {
                $status = 'ok';
                $msg = '';
            }
        } else {
            $status = 'fail';
            $msg = 'no data';
        }

        $ret = json_encode(['status' => $status, 'msg' => $msg, 'data' => $data]);
        $this->SendDebug(__FUNCTION__, 'ret=' . $this->MaskDebug($ret), 0);
        return $ret;
    }

    private function SendCommandWithAuth($url, $postdata)
    {
        if ($this->GetStatus() == IS_INACTIVE) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return false;
        }

        $access_token = $this->GetApiAccessToken();
        if ($access_token == false) {
            return;
        }

        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json;charset=utf-8',
        ];

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, $postdata, 'POST', $data, $err);
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('data=' . $data), 0);
        if ($statuscode == 0) {
            $jdata = json_decode($data, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
            if (isset($jdata['error']['messages'])) {
                $status = 'fail';
                $msg = $jdata['error']['messages'];
            } else {
                $status = 'ok';
                $msg = '';
            }
        } else {
            $status = 'fail';
            $msg = 'no data';
        }

        $ret = json_encode(['status' => $status, 'msg' => $msg, 'data' => $data]);
        $this->SendDebug(__FUNCTION__, 'ret=' . $this->MaskDebug($ret), 0);
        return $ret;
    }

    private function do_HttpRequest($url, $header, $postdata, $mode, &$data, &$err)
    {
        $curl_exec_timeout = $this->ReadPropertyInteger('curl_exec_timeout');
        $curl_exec_attempts = $this->ReadPropertyInteger('curl_exec_attempts');
        $curl_exec_delay = $this->ReadPropertyFloat('curl_exec_delay');

        $this->SendDebug(__FUNCTION__, $this->MaskDebug('http-' . $mode . ': url=' . $url), 0);

        if ($header != '') {
            $this->SendDebug(__FUNCTION__, '    header=' . $this->MaskDebug($header), 0);
        }
        if ($postdata != '') {
            $this->SendDebug(__FUNCTION__, '    postdata=' . $this->MaskDebug($postdata), 0);
        }

        $time_start = microtime(true);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($header) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        }
        switch ($mode) {
            case 'GET':
                break;
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
        }

        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, $curl_exec_timeout);

        $attempt = 1;
        $retry = false;
        do {
            $cdata = curl_exec($ch);
            $cerrno = curl_errno($ch);
            $cerror = $cerrno ? curl_error($ch) : '';
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($cerrno) {
                $this->SendDebug(__FUNCTION__, ' => attempt=' . $attempt . ', got curl-errno ' . $cerrno . ' (' . $cerror . ')', 0);
                IPS_Sleep((int) floor($curl_exec_delay * 1000));
                $retry = true;
            } elseif (in_array($httpcode, [429, 503])) {
                $this->SendDebug(__FUNCTION__, ' => attempt=' . $attempt . ', got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')', 0);
                IPS_Sleep((int) floor($curl_exec_delay * 1000));
                $retry = true;
            } else {
                $retry = false;
            }
        } while ($retry && $attempt++ <= $curl_exec_attempts);

        if (IPS_GetKernelVersion() < 8.5) {
            curl_close($ch);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's, attempts=' . $attempt, 0);
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('    cdata=' . $cdata), 0);

        $statuscode = 0;
        $err = '';
        $data = '';

        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } elseif ($httpcode != 200) {
            if ($httpcode == 401) {
                $statuscode = self::$IS_UNAUTHORIZED;
                $err = 'got http-code ' . $httpcode . ' (unauthorized)';
            } elseif ($httpcode == 403) {
                $statuscode = self::$IS_FORBIDDEN;
                $err = 'got http-code ' . $httpcode . ' (forbidden)';
            } elseif ($httpcode == 406) {
                if (preg_match('#^https://' . self::$api_server . '/api/dropwebhook#', $url)) {
                    $data = $cdata;
                } else {
                    $statuscode = self::$IS_HTTPERROR;
                    $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
                }
            } elseif ($httpcode == 409) {
                $data = $cdata;
            } elseif ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
            } else {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
                // Fehlerangabe von Netatmo übernehmen, z. B. {"error":"invalid_grant"} bzw. {"error":{"code":..,"message":".."}}
                $jerr = @json_decode((string) $cdata, true);
                if (is_array($jerr) && isset($jerr['error'])) {
                    $e = is_array($jerr['error']) ? ($jerr['error']['message'] ?? json_encode($jerr['error'])) : (string) $jerr['error'];
                    $err .= ', error=' . $e;
                }
            }
        } elseif ($cdata == '') {
            $statuscode = self::$IS_NODATA;
            $err = 'no data';
        } else {
            $jdata = json_decode($cdata, true);
            if ($jdata == '') {
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'malformed response';
            } else {
                $data = $cdata;
            }
        }

        $this->SendDebug(__FUNCTION__, '    statuscode=' . $statuscode . ', err=' . $err, 0);
        if ($data != $cdata) {
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('    data=' . $data), 0);
        }

        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        if ($collectApiCallStats) {
            $this->ApiCallCollect($url, $err, $statuscode);
        }

        return $statuscode;
    }
}
