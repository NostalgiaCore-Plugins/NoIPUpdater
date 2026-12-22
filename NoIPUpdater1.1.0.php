<?php

/*
__PocketMine Plugin__
name=NoIPUpdater
version=1.1.0
description=Automatically updates IP on No-IP every 24 hours
author=tema1d
class=NoIPUpdater
apiversion=12.1,12.2
*/

class NoIPUpdater_thread extends Thread{
	public $result, $currIP;
	private $auth, $url;
	public function __construct($auth, $url){
		$this->auth = $auth;
		$this->url = $url;
		$this->start();
	}
	
	public function run(){
		$this->currIP = Utils::getIP(true);
		$auth = $this->auth;
		$url = $this->url."{$this->currIP}";
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			"Authorization: {$auth}",
			"User-Agent: PocketMine-DDNS-Client/1.0 colbux"
		]);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_TIMEOUT, 5);
		$result = curl_exec($ch);
		curl_close($ch);
		$this->result = false;
		if(is_string($result)) $this->result = $result; 
	}
}

class NoIPUpdater implements Plugin {
	const DELAY = 24*60*60*20;
	private $api;
	private $data;
	private $configPath;
	public static $thread = [];
	public function __construct(ServerAPI $api, $server = false) {
		$this->api = $api;
	}

	public function init() {
		$path = $this->api->plugin->configPath($this);
		if (!file_exists($path)) {
			mkdir($path, 0777, true);
		}

		$this->configPath = $path . "config.yml";

		$default = [
			"hostnames" => ["example1.ddns.net"],
			"username" => "your-noip-username",
			"password" => "your-noip-password"
		];

		if (!file_exists($this->configPath)) {
			file_put_contents($this->configPath, yaml_emit($default));
		}

		$this->loadConfig();
		$this->api->console->register("ipupdate", "Manually update IP or reload config", [$this, "onCommand"]);
		$this->api->schedule(20, [$this, "updateIP"], $this);
	}

	private function loadConfig() {
		$this->data = $this->api->plugin->readYAML($this->configPath);

		if (!isset($this->data["hostnames"], $this->data["username"], $this->data["password"]) || !is_array($this->data["hostnames"])) {
			return "Invalid config.yml.";
		}
		return "Config loaded.";
	}

	public function onCommand($cmd, $params, $issuer, $alias) {
		$param = strtolower(trim($params[0] ?? ""));

		if ($param === "reload") {
			return $this->loadConfig();
		} else {
			$this->updateIP($issuer);
			return "IP Update started. You will be notified when the status will become available.";
		}

		return $msg;
	}
	
	public function checkThreadStatus($data){
		$issuer = $data[0];
		$tid = $data[1];
		$stop = false;
		$msg = "";

		if(!(self::$thread[$tid] instanceof NoIPUpdater_thread)) {
			$msg = "No thread was started.";
			$stop = true;
		}else{
			if(!self::$thread[$tid]->isRunning()){
				$result = self::$thread[$tid]->result;
				$currIP = self::$thread[$tid]->currIP;
				$hostnames = implode(",", $this->data["hostnames"]);
				$hostnamesForMSG = implode(", ", $this->data["hostnames"]);
				
				if (is_string($result)) {
					if (strpos($result, "good") === 0 || strpos($result, "nochg") === 0) {
						$msg = "IP updated: {$currIP} -> {$hostnamesForMSG}";
					} else {
						$msg = "No-IP error: " . trim($result);
					}
				} else {
					$msg = "No-IP request error: no response.";
				}
				$stop = true;
			}
		}
		
		if($issuer == $this && $stop){
			$issuer = null;
			$this->api->schedule(self::DELAY, [$this, "updateIP"], $this);
		}
		if($msg != ""){
			if($issuer instanceof Player){
				$issuer->sendChat("[NoIPUpdater] $msg");
			}else{
				console("[NoIPUpdater] $msg");
			}
		}
		if($stop) {
			unset(self::$thread[$tid]);
			return false;
		}
	}
	
	private $tid = 0;
	public function updateIP($issuer = null) {
		$hostnames = implode(",", $this->data["hostnames"]);
		$hostnamesForMSG = implode(", ", $this->data["hostnames"]);
		$user = $this->data["username"];
		$pass = $this->data["password"];
		$auth = "Basic " . base64_encode("{$user}:{$pass}");
		$url = "https://dynupdate.no-ip.com/nic/update?hostname={$hostnames}&myip=";
		self::$thread[++$this->tid] = new NoIPUpdater_thread($auth, $url);
		$this->api->schedule(10, [$this, "checkThreadStatus"], [$issuer, $this->tid], true);
		return false;
	}

	public function __destruct() {}
}

