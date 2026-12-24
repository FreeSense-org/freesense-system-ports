<?php
/*
 * status_monitoring.php
 *
 * part of FreeSense (https://www.freesense.org)
 * Copyright (c) 2008-2026 Rubicon Communications, LLC (Netgate)
 * Copyright (c) 2025-2026 The FreeSense Project
 * All rights reserved.
 *
 * originally part of m0n0wall (http://m0n0.ch/wall)
 * Copyright (C) 2003-2004 Manuel Kasper <mk@neon1.net>.
 * All rights reserved.
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

// See FreeSense-Status_Monitoring.priv.inc for the page priv data for status_monitoring.

require("guiconfig.inc");
require_once("filter.inc");
require("shaper.inc");

/*
 * Check user privileges to test if the user is allowed to disable graphing / reset data.
 */
phpsession_begin();
$guiuser = getUserEntry($_SESSION['Username']);
$guiuser = $guiuser['item'];
$read_only = (is_array($guiuser) && userHasPrivilege($guiuser, "user-config-readonly"));
phpsession_end();

$saveclass = 'success';

function createOptions($dropdown) {
	echo 'var newOptions = ' . json_encode((object)$dropdown, JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
}

//grab rrd filenames
$home = getcwd();
$rrddbpath = "/var/db/rrd/";
chdir($rrddbpath);
$databases = glob("*.rrd");
chdir($home);

function createSlug($string) {

    //Make alphanumeric (removes all other characters)
    $string = preg_replace("/[^a-zA-Z0-9_\s-]/", "", $string);
    //Clean up multiple dashes or whitespaces
    $string = preg_replace("/[\s-]+/", " ", $string);
    //Convert whitespaces and underscore to dash
    $string = preg_replace("/[\s_]/", "-", $string);

    return $string;

}

/*
 * Build the saved view string from the submitted form. Each value is later
 * parsed back and used in the page, so only accept plain tokens
 * (pfSense-SA-26_09).
 */
function status_monitoring_category_from_post() {
	$fields = [
		'left' => 'graph-left',
		'right' => 'graph-right',
		'timePeriod' => 'time-period',
		'resolution' => 'resolution',
		'startDate' => 'start-date',
		'endDate' => 'end-date',
		'startTime' => 'start-time',
		'endTime' => 'end-time',
		'graphtype' => 'graph-type',
		'invert' => 'invert',
		'refresh-interval' => 'refresh-interval',
	];
	$parts = [];
	foreach ($fields as $name => $post_name) {
		$value = (string)($_POST[$post_name] ?? '');
		if (!preg_match('/^[A-Za-z0-9_.:\/+ -]*$/', $value)) {
			$value = '';
		}
		$parts[] = "{$name}={$value}";
	}
	return implode('&', $parts);
}

if(!empty($_POST['view-title'])) {
	$view_title = createSlug($_POST['view-title']);
} else {
	$view_title = !empty($_GET['view']) ? createSlug($_GET['view']) : 'default';
}

$changedesc = gettext("Status: Monitoring:") . " ";
if (!empty($_POST['enable'])) {
	if ($read_only) {
		$savemsg = "Insufficient privileges to make the requested change (read only).";
		$saveclass = 'danger';
	} else {
		if ($_POST['enable'] === 'false') {
			config_del_path('rrd/enable');
			$savemsg = "RRD graphing has been disabled.";
			$changedesc .= gettext("RRD graphing has been disabled.");
		} else {
			config_set_path('rrd/enable', true);
			$savemsg = "RRD graphing has been enabled.";
			$changedesc .= gettext("RRD graphing has been enabled.");
		}
		write_config($changedesc);

		enable_rrd_graphing();
	}
}

if (!empty($_POST['ResetRRD'])) {
	if ($read_only) {
		$savemsg = "Insufficient privileges to make the requested change (read only).";
		$saveclass = 'danger';
	} else {
		mwexec('/bin/rm /var/db/rrd/*');
		enable_rrd_graphing();
		setup_gateways_monitor();
		$savemsg = "RRD data has been cleared. New RRD files have been generated.";

	}
}

//old config that needs to be updated
if(strpos(config_get_path('rrd/category', ""), '&resolution') === false) {
	config_set_path('rrd/category', "left=system-processor&right=&resolution=300&timePeriod=-1d&startDate=&endDate=&startTime=0&endTime=0&graphtype=line&invert=true&refresh-interval=0");
	write_config(gettext("Status: Monitoring: updated old configuration."));
}

//save settings for current view
if (!empty($_POST['save-view'])) {

	$title = $view_title;

	if (!empty(config_get_path('rrd/savedviews', []))) {
		if($title == "default") {
			config_set_path('rrd/category', status_monitoring_category_from_post());
		} else {
			foreach (config_get_path('rrd/savedviews', []) as $key => $view) {
				if($title == createSlug($view['title'])) {
					config_set_path("rrd/savedviews/{$key}/category", status_monitoring_category_from_post());
				}
			}
		}
	} else {
		config_set_path('rrd/category', status_monitoring_category_from_post());
	}

	write_config(gettext("Status Monitoring View Updated"));
	$savemsg = "The current view has been updated.";
}

//add a new view and make sure the string isn't empty
if (!empty($_POST['add-view']) && !empty($view_title) && strtolower($view_title) != "default") {
	$title = $view_title;
	$values = status_monitoring_category_from_post();
	$key = "view" . count(config_get_path('rrd/savedviews', []));
	config_set_path("rrd/savedviews/{$key}", ['title' => $title, 'category' => $values]);
	write_config(gettext("Status Monitoring View Added"));
	$savemsg = "The \"" . htmlspecialchars($title) . "\" view has been added.";
}

$view_removed = false;

//remove current view
if (!empty($_POST['remove-view'])) {

	if (strtolower($view_title) == "default") {
		$savemsg = "Can't remove default view.";
	} else {
		$title = htmlspecialchars($view_title);

		if (!empty(config_get_path('rrd/savedviews', []))) {
			$savedviews = [];
			$view_count = 0;

			foreach (config_get_path('rrd/savedviews', []) as $key => $view) {
				if (createSlug($view['title']) !== $title) {
					$view_key = "view" . $view_count;
					$savedviews[$view_key] = array('title' => $view['title'], 'category' => $view['category']);
					$view_count++;
				}
			}

			config_set_path('rrd/savedviews', $savedviews);
		}

		write_config(gettext("Status Monitoring View Removed"));
		$savemsg = "The \"" . $title . "\" view has been removed.";
		$view_removed = true;
	}

}

$pconfig['enable'] = config_path_enabled('rrd');

//grab settings for the active view
if (!empty(config_get_path('rrd/savedviews', []))) {
	if ($view_title == "default" || $view_removed) {
		$pconfig['category'] = config_get_path('rrd/category', "");
	} else {
		foreach (config_get_path('rrd/savedviews', []) as $key => $view) {
			if ($view_title === createSlug($view['title'])) {
				$pconfig['category'] =  $view['category'];
			}
		}
	}
} else {
	$pconfig['category'] = config_get_path('rrd/category', "");
}

$system = $packets = $quality = $traffic = $captiveportal = $ntpd = $queues = $queuedrops = $dhcpd = $vpnusers = $wireless = $cellular = [];

//populate arrays for dropdowns based on rrd filenames
foreach ($databases as $db) {

	$db_name = substr($db, 0, -4);
	$db_arr = explode("-", $db_name);

	if ($db_arr[0] === "system") {

		switch($db_arr[1]) {
			case "states":
				$system[$db_name] = "States";
				break;
			case "memory":
				$system[$db_name] = "Memory";
				break;
			case "processor":
				$system[$db_name] = "Processor";
				break;
			case "mbuf":
				$system[$db_name] = "Mbuf Clusters";
				break;
			case "sensors":
				$system[$db_name] = "Thermal Sensors";
				break;
			default:
				$system[$db_name] = $db_arr[1];
				break;
		}

	}

	if ($db_arr[1] === "traffic") {

		$friendly = convert_friendly_interface_to_friendly_descr($db_arr[0]);

		if (empty($friendly)) {
			if (substr($db_arr[0], 0, 5) === "ovpns") {
				foreach (config_get_path('openvpn/openvpn-server', []) as $setting) {
					if (empty($setting)) {
						continue;
					}
					if ($setting['vpnid'] === substr($db_arr[0],5)) {
						$friendly = "OpenVPN Server: " . $setting['description'];
					}
				}
				if (empty($friendly)) {
					$friendly = "OpenVPN Server: " . $db_arr[0];
				}
			} else {
				$friendly = $db_arr[0];
			}
		}

		$traffic[$db_name] = $friendly;

	}

	if ($db_arr[1] === "packets") {

		$friendly = convert_friendly_interface_to_friendly_descr($db_arr[0]);

		if (empty($friendly)) {
			if (substr($db_arr[0], 0, 5) === "ovpns") {
				foreach (config_get_path('openvpn/openvpn-server', []) as $setting) {
					if (empty($setting)) {
						continue;
					}
					if ($setting['vpnid'] === substr($db_arr[0],5)) {
						$friendly = "OpenVPN Server: " . $setting['description'];
					}
				}
				if (empty($friendly)) {
					$friendly = "OpenVPN Server: " . $db_arr[0];
				}
			} else {
				$friendly = $db_arr[0];
			}
		}

		$packets[$db_name] = $friendly;

	}

	if ($db_arr[1] === "quality") {
		$quality[$db_name] = $db_arr[0];
	}

	if ($db_arr[1] === "wireless") {
		$wireless[$db_name] = convert_friendly_interface_to_friendly_descr($db_arr[0]);
	}

	if ($db_arr[1] === "cellular") {
		$cellular[$db_name] = convert_friendly_interface_to_friendly_descr($db_arr[0]);
	}

	if ($db_arr[1] === "queues") {
		$queues[$db_name] = convert_friendly_interface_to_friendly_descr($db_arr[0]);
	}

	if ($db_arr[1] === "queuedrops") {
		$queuedrops[$db_name] = convert_friendly_interface_to_friendly_descr($db_arr[0]);
	}

	if ($db_arr[0] === "captiveportal") {
		$captiveportal[$db_name] = $db_arr[1] . "-" . $db_arr[2]; //TODO make $db_arr[2] pretty
	}

	if ($db_arr[0] === "ntpd") {
		$ntpd[$db_name] = "NTP";
	}

	if ($db_arr[1] === "dhcpd") {
		$dhcpd[$db_name] = convert_friendly_interface_to_friendly_descr($db_arr[0]);
	}

	if ($db_arr[1] === "vpnusers") {

		$friendly = convert_friendly_interface_to_friendly_descr($db_arr[0]);

		if (empty($friendly)) {
			if (substr($db_arr[0], 0, 5) === "ovpns") {
				foreach (config_get_path('openvpn/openvpn-server', []) as $setting) {
					if (empty($setting)) {
						continue;
					}
					if ($setting['vpnid'] === substr($db_arr[0],5)) {
						$friendly = "OpenVPN Server: " . $setting['description'];
					}
				}
				if (empty($friendly)) {
					$friendly = "OpenVPN Server: " . $db_arr[0];
				}
			} else {
				$friendly = $db_arr[0];
			}
		}

		$vpnusers[$db_name] = $friendly;
	}

}

// Get the configured options for Show/Hide monitoring settings panel.
$monitoring_settings_form_hidden = !config_path_enabled('system/webgui', 'statusmonitoringsettingspanel');

if ($monitoring_settings_form_hidden) {
	$panel_state = '';
	$panel_body_state = 'show';
} else {
	$panel_state = 'show';
	$panel_body_state = 'show';
}

$status_monitoring = true;

$pgtitle = array(gettext("Status"), gettext("Monitoring"));

$fs_page_css = ['/vendor/uplot/uPlot.min.css', '/css/_freesense-dashboard.css'];
$fs_page_scripts = ['/js/fs-core.js', '/vendor/uplot/uPlot.iife.min.js', '/js/fs-chart.js'];
include("head.inc");

if (!empty($savemsg)) {
	print_info_box($savemsg, $saveclass);
}

$tab_array = array();
$active_tab = false;

if ($view_title == "default" || $view_removed) {

	$active_tab = true;

}

$tab_array[] = array(gettext("Default"), $active_tab, "/status_monitoring.php?view=default");

foreach (config_get_path('rrd/savedviews', []) as $key => $view) {
	$active_tab = false;
	if ($view_title == createSlug($view['title'])) {
		$active_tab = true;
	}
	$view_slug = "/status_monitoring.php?view=" . createSlug($view['title']);
	$tab_array[] = array(htmlspecialchars($view['title']), $active_tab, $view_slug);
}

display_top_tabs($tab_array);

?>

<style>
.fs-mon-titles { display: flex; flex-wrap: wrap; gap: 0 var(--fs-sp-4); font-size: var(--fs-fs-sm); }
.fs-mon-legend { display: flex; flex-wrap: wrap; gap: 0 var(--fs-sp-3); margin: var(--fs-sp-2) 0; }
.fs-mon-legend button { border: 0; background: none; color: var(--fs-text); padding: 4px 2px; cursor: pointer; }
.fs-mon-legend button[aria-pressed="false"] { opacity: .45; text-decoration: line-through; }
.fs-mon-swatch, .fs-legend .fs-mon-swatch { width: 14px; height: 0; border-top: 3px solid; border-radius: 0; display: inline-block; vertical-align: middle; }
.fs-mon-plot { height: 380px; }
.fs-mon-tip td { padding: 0 0 0 8px; white-space: nowrap; }
.fs-mon-tip td:first-child { padding-left: 0; }
.fs-mon-tip td:last-child { text-align: right; font-family: var(--fs-font-mono); font-weight: 600; }
.fs-mon-meta { display: flex; flex-wrap: wrap; gap: 0 var(--fs-sp-4); margin-top: var(--fs-sp-2); color: var(--fs-text-muted); font-size: var(--fs-fs-xs); }
#summary td { font-variant-numeric: tabular-nums; white-space: nowrap; }
@media (max-width: 575px) {
	.fs-mon-plot { height: 280px; }
	.fs-mon-tip td { white-space: normal; }
}
</style>

<form class=" collapse <?=$panel_state?> auto-submit" method="post" action="/status_monitoring.php" id="monitoring-settings-form">
	<div class="card mb-3" id="monitoring-settings-panel">
		<div class="card-header">
			<h2 class="h5 mb-0"><?=gettext("Settings"); ?>
				<span class="widget-heading-icon">
					<a data-bs-toggle="collapse" href="#monitoring-settings-panel_panel-body">
						<i class="fa-solid fa-plus-circle"></i>
					</a>
				</span>
			</h2>
		</div>
		<div id="monitoring-settings-panel_panel-body" class="card-body collapse <?=$panel_body_state?>">
			<div class="row mb-3">
				<label class="col-sm-2 col-form-label">
					Left Axis
				</label>
				<div class="col-sm-5">
					<select class="form-control" id="category-left" name="category-left">
						<option value="system" selected>System</option>
						<option value="traffic">Traffic</option>
						<option value="packets">Packets</option>
						<option value="quality">Quality</option>
						<?php
						if(!empty($captiveportal)) {
							echo '<option value="captiveportal">Captive Portal</option>';
						}
						if(!empty($ntpd)) {
							echo '<option value="ntpd">NTP</option>';
						}
						if(!empty($queues)) {
							echo '<option value="queues">Queues</option>';
						}
						if(!empty($queuedrops)) {
							echo '<option value="queuedrops">Queuedrops</option>';
						}
						if(!empty($dhcpd)) {
							echo '<option value="dhcpd">DHCP</option>';
						}
						if(!empty($vpnusers)) {
							echo '<option value="vpnusers">VPN Users</option>';
						}
						if(!empty($cellular)) {
							echo '<option value="cellular">Cellular</option>';
						}
						if(!empty($wireless)) {
							echo '<option value="wireless">Wireless</option>';
						}
						?>
						<option value="none">None</option>
					</select>

					<span class="help-block">Category</span>
				</div>
				<div class="col-sm-5">
					<select class="form-control" id="graph-left" name="graph-left">
						<option value="system-states">States</option>
						<option value="system-processor" selected>Processes</option>
						<option value="system-memory">Memory</option>
						<option value="system-mbuf">Mbuf Clusters</option>
						<option value="system-sensors">Thermal Sensors</option>
					</select>

					<span class="help-block">Graph</span>
				</div>
			</div>
			<div class="row mb-3">
				<label class="col-sm-2 col-form-label">
					Right Axis
				</label>
				<div class="col-sm-5">
					<select class="form-control" id="category-right" name="category-right">
						<option value="system">System</option>
						<option value="traffic">Traffic</option>
						<option value="packets">Packets</option>
						<option value="quality">Quality</option>
						<?php
						if(!empty($captiveportal)) {
							echo '<option value="captiveportal">Captive Portal</option>';
						}
						if(!empty($ntpd)) {
							echo '<option value="ntpd">NTP</option>';
						}
						if(!empty($queues)) {
							echo '<option value="queues">Queues</option>';
						}
						if(!empty($queuedrops)) {
							echo '<option value="queuedrops">Queuedrops</option>';
						}
						if(!empty($dhcpd)) {
							echo '<option value="dhcpd">DHCP</option>';
						}
						if(!empty($vpnusers)) {
							echo '<option value="vpnusers">VPN Users</option>';
						}
						if(!empty($cellular)) {
							echo '<option value="cellular">Cellular</option>';
						}
						if(!empty($wireless)) {
							echo '<option value="wireless">Wireless</option>';
						}
						?>
						<option value="none" selected>None</option>
					</select>

					<span class="help-block">Category</span>
				</div>
				<div class="col-sm-5">
					<select class="form-control" id="graph-right" name="graph-right" disabled>
					</select>

					<span class="help-block">Graph</span>
				</div>
			</div>
			<div class="row mb-3">
				<label class="col-sm-2 col-form-label">
					Options
				</label>
				<div class="col-sm-2">
					<select class="form-control" id="time-period" name="time-period">
						<option value="-4y">4 Years</option>
						<option value="-1y">1 Year</option>
						<option value="-3m">3 Months</option>
						<option value="-1m">1 Month</option>
						<option value="-1w">1 Week</option>
						<option value="-2d">2 Days</option>
						<option value="-1d" selected>1 Day</option>
						<option value="-8h">8 Hours</option>
						<option value="-1h">1 Hour</option>
						<option value="custom">Custom</option>
					</select>

					<span class="help-block">Time Period</span>
				</div>
				<div class="col-sm-2">
					<select class="form-control" id="resolution" name="resolution">
						<option value="86400">1 Day</option>
						<option value="3600">1 Hour</option>
						<option value="300" selected>5 Minutes</option>
						<option value="60" disabled>1 Minute</option>
					</select>

					<span class="help-block">Resolution</span>
				</div>
				<div class="col-sm-2">
					<select class="form-control" id="graph-type" name="graph-type">
						<option value="area">Area</option>
						<option value="bar">Bar</option>
						<option value="line" selected>Line</option>
					</select>

					<span class="help-block">Graph Type</span>
				</div>
				<div class="col-sm-2">
					<select class="form-control" id="invert" name="invert">
						<option value="true" selected>On</option>
						<option value="false">Off</option>
					</select>

					<span class="help-block">Inverse</span>
				</div>
				<div class="col-sm-2">
					<select class="form-control" data-bs-toggle="tooltip" data-trigger="hover" data-placement="top" title="You must save this view for the refresh interval to take effect." id="refresh-interval" name="refresh-interval">
						<option value="0" selected>Never</option>
						<option value="60000">1 Minute</option>
						<option value="300000">5 Minutes</option>
						<option value="600000">10 Minutes</option>
					</select>

					<span class="help-block">Refresh Interval</span>
				</div>
			</div>
			<div class="row mb-3" id="custom-time" style="display:none;">
				<label class="col-sm-2 col-form-label">
					Custom Period<br /><span class="badge" title="This feature is in BETA">BETA</span>
				</label>
				<div class="col-sm-2">
					<input type="text" class="form-control" id="start-date" name="start-date" disabled>

					<span class="help-block">Start Date <small>(MM/DD/YYYY)</small></span>
				</div>
				<div class="col-sm-2">
					<input type="number" class="form-control" value="0" id="start-time" name="start-time" min="0" max="23" step="1" disabled>

					<span class="help-block">Start Hour (0-23)</span>
				</div>
				<div class="col-sm-2">
					<input type="text" class="form-control" id="end-date" name="end-date" disabled>

					<span class="help-block">End Date <small>(MM/DD/YYYY)</small></span>
				</div>
				<div class="col-sm-2">
					<input type="number" class="form-control" value="0" id="end-time" name="end-time" min="0" max="23" step="1" disabled>

					<span class="help-block">End Hour (0-23)</span>
				</div>
			</div>
			<div class="row mb-3">
				<label class="col-sm-2 col-form-label">
					Settings
				</label>
				<div class="col-sm-2">
					<button class="btn btn-sm btn-info" type="button" value="true" name="settings" id="settings"><i class="fa-solid fa-cog fa-lg"></i> Display Advanced</button>
				</div>
				<div class="col-sm-4">
					<button class="btn btn-sm btn-primary" type="submit" value="true" name="save-view" id="save-view" style="display:none;"><i class="fa-solid fa-save fa-lg"></i> Save View</button>
					<button class="btn btn-sm btn-primary" type="button" value="true" name="add-view" id="add-view" style="display:none;"><i class="fa-solid fa-plus fa-lg"></i> Add View</button>
					<button class="btn btn-sm btn-primary" type="submit" value="true" name="remove-view" id="remove-view" style="display:none;"><i class="fa-solid fa-trash-can fa-lg"></i> Remove View</button>
				</div>
				<div class="col-sm-4">
					<?php
					if ($pconfig['enable']) {
						echo '<button class="btn btn-sm btn-danger" type="submit" value="false" name="enable" id="enable" style="display:none;"><i class="fa-solid fa-ban fa-lg"></i> Disable Graphing</button>';
					} else {
						echo '<button class="btn btn-sm btn-success" type="submit" value="true" name="enable" id="enable" style="display:none;"><i class="fa-solid fa-check fa-lg"></i> Enable Graphing</button>';
					}
					?>
					<button class="btn btn-sm btn-danger" type="submit" value="true" name="ResetRRD" id="ResetRRD" style="display:none;"><i class="fa-solid fa-trash-can fa-lg"></i> Reset Data</button>
				</div>
			</div>
			<div class="row mb-3">
				<label class="col-sm-2 col-form-label">
					&nbsp;
				</label>
				<div class="col-sm-10">
					<button class="btn btn-sm btn-primary update-graph" type="button"><i class="fa-solid fa-arrows-rotate fa-lg"></i> Update Graphs</button>
				</div>
			</div>
		</div>
	</div>
	<input type="hidden" id="view-title" name="view-title" value="<?=htmlspecialchars($view_title)?>">
</form>

<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title">Interactive Graph</h2></div>
	<div class="panel-body p-3">
		<div class="alert alert-info" id="loading-msg" role="status">Loading Graph...</div>
		<div id="chart-error" class="alert alert-danger" role="alert" style="display: none;"></div>
		<div id="monitoring-chart" style="display: none;">
			<div class="fs-mon-titles" id="graph-titles"></div>
			<div class="fs-mon-legend" id="graph-legend" role="group" aria-label="Data series"></div>
			<div class="fs-chart fs-mon-plot" id="graph-plot" role="img"></div>
			<div class="fs-mon-meta" id="graph-meta"></div>
		</div>
	</div>
</div>

<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title">Data Summary</h2></div>
	<div class="panel-body table-responsive">
		<table id="summary" class="table table-hover">
			<thead>
				<tr>
					<th></th>
					<th>Minimum</th>
					<th>Average</th>
					<th>Maximum</th>
					<th>Last</th>
					<th>95th Percentile</th>
				</tr>
			</thead>
			<tbody></tbody>
		</table>
	</div>
</div>

<div class="infoblock">
	<div class="alert alert-info clearfix" role="alert">
		<div class="float-start">
			<p>This tool allows comparison of RRD databases on two different Y axes.</p>

			<p>Graph data series visibility can be toggled by clicking on the labels in the legend. A single click toggles visibility and a double click hides all the others, except for that one.</p>
		</div>
	</div>
</div>

<script type="text/javascript">

//<![CDATA[
events.push(function() {

	//lookup axis labels based on graph name
	var rrdLookup = {
		"states": "States, IP",
		"throughput": "Bits Per Second",
		"cpu": "building",
		"processor": "Utilization, Number",
		"memory": "Utilization, Percent",
		"mbuf": "Utilization, Percent",
		"sensors": "Temperature, °C",
		"packets": "Packets Per Second",
		"vpnusers": "Users",
		"quality": "Milliseconds, Percent",
		"traffic": "Bits Per Second",
		"queues" : "Bits Per Second",
		"queuedrops" : "Drops Per Second",
		"wireless" : "snr / channel / rate",
		"cellular" : "Signal"
	};

	//lookup human readable time based on number of seconds
	var stepLookup = {
		"60": "1 Minute",
		"300": "5 Minutes",
		"3600": "1 Hour",
		"86400": "1 Day"
	};

	/*
	 * Every time on the page is the firewall's own local time, whatever the
	 * browser's time zone is. wallClock() returns a Date whose UTC fields are
	 * the firewall's date and time at that moment, daylight saving included.
	 */
	var serverOffset = <?=(int)date('Z')?>;
	var serverZone = null;
	try {
		serverZone = new Intl.DateTimeFormat('en-US', {timeZone: <?=json_encode(date_default_timezone_get())?>, hourCycle: 'h23',
		    year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric'});
	} catch (e) {
		//the browser does not know this zone: use the current UTC offset for all times
	}

	function wallClock(epoch) {
		if (!serverZone) {
			return new Date((epoch + serverOffset) * 1000);
		}
		var p = {};
		serverZone.formatToParts(new Date(epoch * 1000)).forEach(function(part) { p[part.type] = parseInt(part.value, 10); });
		return new Date(Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second));
	}

	function zoneOffset(epoch) {
		return Math.round(wallClock(epoch).getTime() / 1000 - epoch);
	}

	$("[data-bs-toggle=tooltip]").tooltip({
		placement: $(this).data("placement") || 'top'
	});

	/***
	**
	** Control Settings Behavior
	**
	***/

	//create the dropdown options for all the different graph types
	$('select[id^="category-"]').on('change', function() {

		var categoryId = this.id.split("-");

		switch(this.value) {
			case "system":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($system); ?>
				break;
			case "traffic":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($traffic); ?>
				break;
			case "packets":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($packets); ?>
				break;
			case "quality":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($quality); ?>
				break;
			case "captiveportal":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($captiveportal); ?>
				break;
			case "ntpd":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($ntpd); ?>
				break;
			case "queues":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($queues); ?>
				break;
			case "queuedrops":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($queuedrops); ?>
				break;
			case "dhcpd":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($dhcpd); ?>
				break;
			case "vpnusers":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($vpnusers); ?>
				break;
			case "wireless":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($wireless); ?>
				break;
			case "cellular":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", false );
				<?php createOptions($cellular); ?>
				break;
			case "none":
				$("#graph-" + categoryId[1]).empty().prop( "disabled", true );
				break;
		}

		$.each(newOptions, function(value,key) {
			$("#graph-" + categoryId[1]).append($('<option>').val(value).text(key));
		});

	});

	$('#time-period').on('change', function() {
		$( "#resolution" ).prop( "disabled", false );
		$( "#custom-time" ).hide();
		$( "#start-date" ).prop( "disabled", true );
		$( "#end-date" ).prop( "disabled", true );
		$( "#start-time" ).prop( "disabled", true );
		$( "#end-time" ).prop( "disabled", true );

		switch(this.value) {
			case "-3m":
			case "-1y":
			case "-4y":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400" selected>1 Day</option>');
				$("#resolution").append('<option value="3600" disabled>1 Hour</option>');
				$("#resolution").append('<option value="300" disabled>5 Minutes</option>');
				$("#resolution").append('<option value="60" disabled>1 Minute</option>');
				break;
			case "-1m":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400" selected>1 Day</option>');
				$("#resolution").append('<option value="3600">1 Hour</option>');
				$("#resolution").append('<option value="300" disabled>5 Minutes</option>');
				$("#resolution").append('<option value="60" disabled>1 Minute</option>');
				break;
			case "-1w":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400">1 Day</option>');
				$("#resolution").append('<option value="3600" selected>1 Hour</option>');
				$("#resolution").append('<option value="300" disabled>5 Minutes</option>');
				$("#resolution").append('<option value="60" disabled>1 Minute</option>');
				break;
			case "-1d":
			case "-2d":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400">1 Day</option>');
				$("#resolution").append('<option value="3600">1 Hour</option>');
				$("#resolution").append('<option value="300" selected>5 Minutes</option>');
				$("#resolution").append('<option value="60" disabled>1 Minute</option>');
				break;
			case "-8h":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400" disabled>1 Day</option>');
				$("#resolution").append('<option value="3600">1 Hour</option>');
				$("#resolution").append('<option value="300" selected>5 Minutes</option>');
				$("#resolution").append('<option value="60">1 Minute</option>');
				break;
			case "-1h":
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400" disabled>1 Day</option>');
				$("#resolution").append('<option value="3600">1 Hour</option>');
				$("#resolution").append('<option value="300">5 Minutes</option>');
				$("#resolution").append('<option value="60" selected>1 Minute</option>');
				break;
			case "custom":
				$( "#resolution" ).empty().append('<option value="highest">Highest Available</option>');
				$( "#start-date" ).prop( "disabled", false );
				$( "#end-date" ).prop( "disabled", false );
				$( "#start-time" ).prop( "disabled", false );
				$( "#end-time" ).prop( "disabled", false );
				$( "#custom-time" ).show();
				break;
			default:
				$("#resolution").empty().prop( "disabled", false );
				$("#resolution").append('<option value="86400">1 Day</option>');
				$("#resolution").append('<option value="3600">1 Hour</option>');
				$("#resolution").append('<option value="300" selected>5 Minutes</option>');
				$("#resolution").append('<option value="60">1 Minute</option>');
				break;
			}

	});

	function convertToEpoch(datestring) {
		var parts = datestring.match(/(\d{2})\/(\d{2})\/(\d{4})\:(\d{1,2})/);

		if(!parts || (parts[1].length > 2 || parts[2].length > 2 || parts[3].length > 4 || parts[4].length > 2)) {
			return false;
		}

		var wall = Date.UTC(parts[3], parts[1]-1, parts[2], parts[4]) / 1000;

		//the offset at that time, not today's
		return wall - zoneOffset(wall - zoneOffset(wall));
	}

	function createSlug(string) {

	    return string.toString()
			.replace(/\s+/g, '-')       // Replace spaces with -
			.replace(/[^\w\-]+/g, '')   // Remove all non-word chars
			.replace(/\-\-+/g, '-')     // Replace multiple - with single -
			.replace(/^-+/, '')         // Trim - from start of text
			.replace(/-+$/, '');        // Trim - from end of text

	}

	/***
	**
	** Grab graphing options on submit
	**
	***/

	//TODO work in more validation
	function getOptions() {
		var graphLeft = $( "#graph-left" ).val();
		var graphRight = $( "#graph-right" ).val();
		var startDate = $( "#start-date" ).val();
		var endDate = $( "#end-date" ).val();
		var startTime = $( "#start-time" ).val();
		var endTime = $( "#end-time" ).val();
		var timePeriod = $( "#time-period" ).val();
		var resolution = $( "#resolution" ).val();
		var graphtype = $( "#graph-type" ).val();
		var invert = $( "#invert" ).val();
		var refreshInterval = $( "#refresh-interval" ).val();

		var start = '';
		var end = '';

		//convert dates to epoch and validate
		if(timePeriod === "custom" && startDate && endDate) { //TODO check if both are valid dates
			start = convertToEpoch(startDate + ":" + startTime);
			end = convertToEpoch(endDate + ":" + endTime);

			if(!start || !end) {
				show_error("Invalid Date/Time in Custom Period.");
				return false;
			}
		}

		//a disabled graph list has no value: "null" tells the server that this axis is not used
		var graphOptions = $.map({left: String(graphLeft), right: String(graphRight), start: start, end: end, resolution: resolution,
		    timePeriod: timePeriod, graphtype: graphtype, invert: invert, refreshInterval: refreshInterval}, function(value, name) {
			return name + '=' + encodeURIComponent(value);
		}).join('&');

		return graphOptions;
	}

	$( "#start-date" ).datepicker({
      defaultDate: "-1w",
      changeMonth: true,
      changeYear: true,
      maxDate: new Date
    });

    $( "#end-date" ).datepicker({
      changeMonth: true,
      changeYear: true,
    });

	function applySettings(defaults) {

		var allOptions = defaults.split("&");

		allOptions.forEach(function(entry) {

			var currentOption = entry.split("=");

			if(currentOption[0] === "left" || currentOption[0] === "right") {

				var rrdDb = currentOption[1].split("-");

				if(rrdDb[0]) {

					if (rrdDb[0] === "system") {
						$( "#category-" + currentOption[0] ).val(rrdDb[0]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "traffic") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "packets") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "quality") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "queues") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "queuedrops") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[0] === "captiveportal") {
						$( "#category-" + currentOption[0] ).val(rrdDb[0]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[0] === "ntpd") {
						$( "#category-" + currentOption[0] ).val(rrdDb[0]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "dhcpd") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "vpnusers") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "wireless") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

					if (rrdDb[1] === "cellular") {
						$( "#category-" + currentOption[0] ).val(rrdDb[1]).change();
						$( "#graph-" + currentOption[0] ).val(currentOption[1]);
					}

				} else {
					$( "#category-" + currentOption[0] ).val("none").change();
				}

			}

			if(currentOption[0] === "timePeriod") {
				$( "#time-period" ).val(currentOption[1]).change();
			}

			if(currentOption[0] === "startDate") {
				$( "#start-date" ).val(currentOption[1]);
			}

			if(currentOption[0] === "endDate") {
				$( "#end-date" ).val(currentOption[1]);
			}

			if(currentOption[0] === "startTime") {
				$( "#start-time" ).val(currentOption[1]);
			}

			if(currentOption[0] === "endTime") {
				$( "#end-time" ).val(currentOption[1]);
			}

			if(currentOption[0] === "resolution") {
				$( "#resolution" ).val(currentOption[1]);
			}

			if(currentOption[0] === "graphtype") {
				$( "#graph-type" ).val(currentOption[1]);
			}

			if(currentOption[0] === "invert") {
				$( "#invert" ).val(currentOption[1]);
			}

			if(currentOption[0] === "refresh-interval") {
				$( "#refresh-interval" ).val(currentOption[1]);
			}

		}, this);

	}

	applySettings(<?=json_encode((string)$pconfig['category'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?>);

	$( "#add-view" ).click(function() {

	    var view_title;
	    var dupe_title = true;
	    var current_titles = [];

	    //Grab current views listed in the page navigation
	    $( "ul.nav-pills li" ).each(function( index, element ) {

			var this_title = $(this).find('a:first').attr('href').split('=');

			current_titles.push(this_title[1].toLowerCase());

	    });

	    do {

			view_title=prompt("Enter a unique title for your view:");
			if(view_title == null){
				return;
			}
	        var title_slug = createSlug(view_title);

	        if(jQuery.inArray(title_slug.toLowerCase(), current_titles) !== -1) {

				alert('That title is already used, try again.');

	        } else {

				dupe_title = false;

	        }

	    }
	    while(dupe_title);

	    $('#view-title').val(view_title);

	    var input = $("<input>")
               .attr("type", "hidden")
               .attr("name", "add-view").val("true");

		$('#monitoring-settings-form').append($(input));

		$('#monitoring-settings-form').submit();

	});

	$( ".update-graph" ).click(function() {
		draw_graph();
	});

	$( "#settings" ).click(function() {
		($(this).text().trim() === 'Display Advanced') ? $(this).html('<i class="fa-solid fa-cog fa-lg"></i> Hide Advanced') : $(this).html('<i class="fa-solid fa-cog fa-lg"></i> Display Advanced');
		$("#save-view").toggle();
		$("#add-view").toggle();
		$("#remove-view").toggle();
		$("#enable").toggle();
		$("#ResetRRD").toggle();
	});

	/***
	**
	** Graph data
	**
	***/

	function show_error(message) {
		$("#loading-msg").hide();
		$("#chart-error").show().text('Error: ' + message);
	}

	//Post the options and hand over the list of data series, or say what went wrong.
	function fetch_graph(options, done, failed) {
		var request = $.ajax({url: "/rrd_fetch_json.php", type: "post", data: options, dataType: "text"});

		request.then(function(text) {
			var json;

			if (fsSessionEnded(text)) {
				stop_refresh();
				$("#loading-msg").hide();
				return;
			}

			try {
				json = JSON.parse(text);
			} catch (e) {
				return failed("The firewall did not return graph data.");
			}

			if (json && json.error) {
				return failed(json.error);
			}

			if (!Array.isArray(json) || !json.length) {
				return failed("There is no graph to show. Select a graph for the left or the right axis.");
			}

			done(json);
		}, function(xhr, status) {
			if (status !== "abort") {
				failed(xhr.status ? "The graph data could not be loaded (HTTP " + xhr.status + ")." : "The firewall did not answer.");
			}
		});

		return request;
	}

	/*
	 * One time column for all series, and every series lined up with it. The
	 * axes can have different steps: undefined means that the series has no
	 * sample at that time, null that the sample has no value (a gap).
	 */
	function align_series(json) {
		var index = {};
		var times = [];

		json.forEach(function(d) {
			d.values.forEach(function(point) { index[point[0]] = 0; });
		});
		times = Object.keys(index).map(Number).sort(function(a, b) { return a - b; });
		times.forEach(function(time, i) { index[time] = i; });

		var series = json.map(function(d, i) {
			var values = new Array(times.length);
			d.values.forEach(function(point) {
				values[index[point[0]]] = (typeof point[1] === "number") ? point[1] : null;
			});

			var right = (Number(d.yAxis) === 2);

			return {
				id: (right ? "right:" : "left:") + d.key,
				label: d.key + (right ? " (right axis)" : ""),
				right: right,
				invert: !!d.invert,
				//a total is the sum of other series, so it is never stacked on them
				total: / total$/.test(d.key),
				si: (d.format === "s"),
				unit: d.unit_acronym || "",
				unitName: d.unit_desc || "",
				min: d.min, avg: d.avg, max: d.max,
				ninetyfifth: !!d.ninetyfifth,
				values: values,
				//eight colours, then the same ones again as dashed and dotted lines
				color: "--fs-series-" + (i % 8 + 1),
				dash: [null, [7, 4], [2, 3]][Math.floor(i / 8) % 3]
			};
		});

		return {times: times.map(function(time) { return time / 1000; }), series: series};
	}

	/***
	**
	** Numbers and times
	**
	***/

	var prefixes = {"-12": "p", "-9": "n", "-6": "µ", "-3": "m", "0": "", "3": "k", "6": "M", "9": "G", "12": "T", "15": "P"};

	//1234567 -> [1.234567, "M"]
	function si_split(value) {
		var exponent = value ? Math.floor(Math.log10(Math.abs(value)) / 3 + 1e-9) * 3 : 0;
		exponent = Math.max(-12, Math.min(15, exponent));
		return [value / Math.pow(10, exponent), prefixes[exponent]];
	}

	function format_value(series, value) {
		if (typeof value !== "number") {
			return "\u2014";
		}
		if (series.si) {
			var parts = si_split(value);
			return parts[0].toFixed(2) + " " + parts[1];
		}
		//really small numbers need more decimals
		return value.toFixed((value !== 0 && Math.abs(value) < .01) ? 6 : 2) + " ";
	}

	function pad(number) {
		return String(number).padStart(2, "0");
	}

	function format_date(wall) {
		return wall.getUTCFullYear() + "-" + pad(wall.getUTCMonth() + 1) + "-" + pad(wall.getUTCDate());
	}

	function format_time(epoch) {
		var wall = wallClock(epoch);
		return format_date(wall) + " " + pad(wall.getUTCHours()) + ":" + pad(wall.getUTCMinutes()) + ":" + pad(wall.getUTCSeconds());
	}

	/***
	**
	** The graph (uPlot, https://github.com/leeoniya/uPlot)
	**
	***/

	var plotArea = document.getElementById("graph-plot");
	var graph = null;		//what is on screen: the request, the aligned data and the chart type
	var plot = null;		//its uPlot
	var hiddenSeries = {};	//series switched off in the legend, by id

	function visible(series) {
		return !hiddenSeries[series.id];
	}

	/*
	 * What is drawn for each series: its values, below zero when inverted.
	 * In an area graph the visible series of an axis are stacked, upwards and
	 * downwards from zero; "from" is where the area of a series starts.
	 */
	function plot_values() {
		var stacks = {};

		return graph.series.map(function(series) {
			var stacked = (graph.type === "area") && !series.total && visible(series);
			var from = [];
			var to = series.values.map(function(value, i) {
				if (typeof value !== "number") {
					return value;
				}
				value = series.invert ? -value : value;
				if (!stacked) {
					return value;
				}
				var key = (series.right ? "r" : "l") + (value < 0 ? "-" : "+") + i;
				from[i] = stacks[key] || 0;
				stacks[key] = from[i] + value;
				return stacks[key];
			});
			return {from: from, to: to};
		});
	}

	function area_path(from) {
		var line = uPlot.paths.linear();

		return function(u, s, first, last) {
			var paths = line(u, s, first, last);
			if (!paths) {
				return paths;
			}
			var scale = u.series[s].scale;
			var area = new Path2D();
			var points = [];
			for (var i = first; i <= last; i++) {
				if (typeof u.data[s][i] === "number") {
					points.push(i);
				}
			}
			points.forEach(function(i, n) {
				area[n ? "lineTo" : "moveTo"](u.valToPos(u.data[0][i], "x", true), u.valToPos(u.data[s][i], scale, true));
			});
			points.reverse().forEach(function(i) {
				area.lineTo(u.valToPos(u.data[0][i], "x", true), u.valToPos(from[i], scale, true));
			});
			area.closePath();
			paths.fill = area;
			return paths;
		};
	}

	//Bars side by side: number "position" of "count" at each time.
	function bar_path(position, count, step) {
		return function(u, s, first, last) {
			var scale = u.series[s].scale;
			var bars = new Path2D();
			var group = Math.abs(u.valToPos(u.data[0][0] + step, "x", true) - u.valToPos(u.data[0][0], "x", true)) * .8;
			var width = group / count;
			var zero = u.valToPos(0, scale, true);
			for (var i = first; i <= last; i++) {
				if (typeof u.data[s][i] === "number") {
					var top = u.valToPos(u.data[s][i], scale, true);
					bars.rect(u.valToPos(u.data[0][i], "x", true) - group / 2 + position * width, Math.min(top, zero), Math.max(width, 1), Math.abs(top - zero));
				}
			}
			return {stroke: null, fill: bars, clip: null, band: null, gaps: null, flags: 1};
		};
	}

	function y_range(u, min, max) {
		if (min === null || max === null) {
			return [0, 1];
		}
		if (graph.type !== "line") {
			min = Math.min(min, 0);
			max = Math.max(max, 0);
		}
		var room = (max - min) * .05 || Math.abs(max) * .1 || 1;
		//room around the lines, but not past zero
		return [(min >= 0) ? Math.max(0, min - room) : min - room, (max <= 0) ? Math.min(0, max + room) : max + room];
	}

	function y_axis(right, text, grid, font, narrow) {
		var mine = graph.series.filter(function(series) { return series.right === right; });
		var shown = mine.filter(visible);
		//below zero are the inverted series: label them with their real value
		var mirrored = shown.some(function(series) { return series.invert; }) && !shown.some(function(series) {
			return !series.invert && series.values.some(function(value) { return value < 0; });
		});

		return {
			show: shown.length > 0,
			scale: right ? "right" : "left", side: right ? 1 : 3,
			stroke: text, font: font, gap: 6, ticks: {show: false},
			label: narrow ? null : (rrdLookup[(right ? graph.request.right : graph.request.left).split("-")[1]] || null),
			labelFont: font, labelSize: 22,
			//one set of grid lines is enough
			grid: {show: !right || !graph.series.some(function(series) { return !series.right && visible(series); }), stroke: grid, width: 1},
			values: function(u, splits, axis, space, step) {
				return splits.map(function(value) {
					value = mirrored ? Math.abs(value) : value;
					if (Math.abs(value) >= 1000) {
						var parts = si_split(value);
						return Number(parts[0].toPrecision(4)) + parts[1];
					}
					return value.toFixed(Math.min(9, Math.max(0, -Math.floor(Math.log10(step) + 1e-9))));
				});
			},
			size: function(u, values, axis, cycle) {
				if (cycle > 1) {
					return u.axes[axis]._size;
				}
				u.ctx.save();
				u.ctx.font = u.axes[axis].font[0];
				var width = Math.max.apply(null, (values || [""]).map(function(value) { return u.ctx.measureText(value).width; }));
				u.ctx.restore();
				return Math.ceil(width / uPlot.pxRatio) + 12;
			}
		};
	}

	function show_tooltip(u) {
		var tip = $("#graph-tip");
		var at = u.cursor.idx;

		if (at === null || at === undefined || u.cursor.left < 0) {
			tip.prop("hidden", true);
			return;
		}

		var rows = $("<tbody>");
		graph.series.filter(visible).forEach(function(series) {
			//the axes can have different steps: show the sample before when there is none at this time
			var i = at;
			while (i > 0 && series.values[i] === undefined) {
				i--;
			}
			rows.append($("<tr>").append($("<td>").append(swatch(series)), $("<td>").text(series.label),
				$("<td>").text(format_value(series, series.values[i]) + series.unit)));
		});

		tip.empty().append($('<div class="fs-chart-tip-t">').text(format_time(graph.times[at])), $("<table>").append(rows)).prop("hidden", false);

		//beside the cursor, on the side with more room
		var x = u.cursor.left + u.over.offsetLeft;
		var left = (x > plotArea.clientWidth / 2) ? x - tip.outerWidth() - 14 : x + 14;
		tip.css({top: "4px", left: Math.max(0, Math.min(left, plotArea.clientWidth - tip.outerWidth())) + "px"});
	}

	function swatch(series) {
		return $('<i class="fs-mon-swatch" aria-hidden="true">').css({
			borderColor: "var(" + series.color + ")",
			borderTopStyle: !series.dash ? "solid" : (series.dash[0] > 2 ? "dashed" : "dotted")
		});
	}

	function build_plot() {
		if (plot) {
			plot.destroy();
		}
		$(plotArea).empty();

		var narrow = plotArea.clientWidth < 576;
		var font = "11px " + getComputedStyle(document.body).fontFamily;
		var text = FS.cssVar("--fs-text-muted", plotArea);
		var grid = FS.cssVar("--fs-border", plotArea);
		var times = graph.times;
		var span = times[times.length - 1] - times[0];
		var shown = graph.series.filter(visible);
		var drawn = plot_values();

		plot = new uPlot({
			width: plotArea.clientWidth,
			height: plotArea.clientHeight,
			padding: [10, null, 0, null],
			legend: {show: false},
			cursor: {y: false, points: {show: graph.type !== "bar", size: 6}, drag: {x: false, y: false}},
			//uPlot reads the local fields of this Date to find round hours and days
			tzDate: function(epoch) {
				var wall = wallClock(epoch);
				return new Date(wall.getUTCFullYear(), wall.getUTCMonth(), wall.getUTCDate(), wall.getUTCHours(), wall.getUTCMinutes(), wall.getUTCSeconds());
			},
			scales: {
				x: {range: function(u, min, max) {
					var side = (graph.type === "bar" || min === max) ? graph.step / 2 : 0;
					return [min - side, max + side];
				}},
				left: {range: y_range},
				right: {range: y_range}
			},
			axes: [{
				stroke: text, font: font, grid: {stroke: grid, width: 1}, ticks: {show: false}, size: 28, space: (span > 86400) ? 90 : 60,
				//daily samples: days only, no hours in between
				filter: function(u, splits, axis, space, step) {
					return splits.map(function(epoch) {
						return (graph.step >= 86400 && step < 86400 && wallClock(epoch).getUTCHours() !== 0) ? null : epoch;
					});
				},
				values: function(u, splits, axis, space, step) {
					return splits.map(function(epoch) {
						if (epoch === null) {
							return "";
						}
						var wall = wallClock(epoch);
						if (step >= 86400 || graph.step >= 86400) {
							return (span > 300 * 86400) ? format_date(wall) : pad(wall.getUTCMonth() + 1) + "/" + pad(wall.getUTCDate());
						}
						return ((span > 86400) ? pad(wall.getUTCMonth() + 1) + "/" + pad(wall.getUTCDate()) + " " : "") +
							pad(wall.getUTCHours()) + ":" + pad(wall.getUTCMinutes());
					});
				}
			}, y_axis(false, text, grid, font, narrow), y_axis(true, text, grid, font, narrow)],
			series: [{}].concat(graph.series.map(function(series, i) {
				var color = FS.cssVar(series.color, plotArea);
				var options = {
					label: series.label, show: visible(series), scale: series.right ? "right" : "left",
					stroke: color, width: 1.5, dash: series.dash || undefined, points: {show: times.length === 1}
				};
				if (graph.type === "bar") {
					options.width = 0;
					options.points.show = false;
					options.fill = FS.chart.alpha(color, series.dash ? .5 : .9);
					options.paths = bar_path(shown.indexOf(series), shown.length, graph.step);
				} else if (graph.type === "area" && !series.total) {
					options.fill = FS.chart.alpha(color, .35);
					options.paths = area_path(drawn[i].from);
				}
				return options;
			})),
			hooks: {setCursor: [show_tooltip]}
		}, [times].concat(drawn.map(function(values) { return values.to; })), plotArea);

		$(plotArea).append($('<div class="fs-chart-tip fs-mon-tip" id="graph-tip" hidden>'));
	}

	function update_legend() {
		$("#graph-legend button").each(function(i) {
			$(this).attr("aria-pressed", visible(graph.series[i]) ? "true" : "false");
		});
	}

	//Hiding the last visible series shows them all again.
	function all_hidden() {
		return !graph.series.some(visible);
	}

	function build_legend() {
		$("#graph-legend").empty().append(graph.series.map(function(series) {
			return $('<button type="button" class="fs-legend">').append(swatch(series), document.createTextNode(series.label))
				.on("click", function() {
					hiddenSeries[series.id] = visible(series);
					if (all_hidden()) {
						hiddenSeries = {};
					}
					update_legend();
					build_plot();
				})
				.on("dblclick", function() {
					graph.series.forEach(function(other) { hiddenSeries[other.id] = (other !== series); });
					update_legend();
					build_plot();
				})[0];
		}));
		update_legend();
	}

	function axis_title(side) {
		return [$("#category-" + side + " option:selected").text(), $("#graph-" + side + " option:selected").text()].filter(Boolean).join(" \u2013 ");
	}

	//The settings as they are now; an automatic refresh asks for the same graph again.
	function current_request() {
		var options = getOptions();

		return options && {
			options: options,
			left: String($("#graph-left").val()),
			right: String($("#graph-right").val()),
			type: $("#graph-type").val(),
			titles: ["Left Axis: " + axis_title("left"), "Right Axis: " + axis_title("right")],
			period: $("#time-period option:selected").text()
		};
	}

	var pending = null;

	function draw_graph(refresh) {
		var request = (refresh && graph) ? graph.request : current_request();

		if (pending) {
			pending.abort();
		}

		if (!request) {
			$("#monitoring-chart").hide();
			return;
		}

		if (!refresh) {
			$("#monitoring-chart").hide();
			$("#chart-error").hide();
			$("#loading-msg").show();
		}

		//a failed refresh leaves the last graph on screen
		var failed = function(message) {
			if (!refresh) {
				graph = null;
				$("#summary tbody").empty();
			}
			show_error(message);
		};

		pending = fetch_graph(request.options, function(json) {
			var data = align_series(json);
			if (!data.times.length) {
				return failed("There is no data for this time period.");
			}

			//another graph starts with every series visible
			if (!graph || graph.request.left !== request.left || graph.request.right !== request.right) {
				hiddenSeries = {};
			}
			graph = {request: request, type: request.type, step: Number(json[0].step) || 300, times: data.times, series: data.series};
			if (all_hidden()) {
				hiddenSeries = {};
			}

			$("#loading-msg, #chart-error").hide();
			$("#monitoring-chart").show();
			$(plotArea).attr("aria-label", request.titles.join(", ") + ", " + request.period);
			$("#graph-titles").empty().append(request.titles.map(function(title) { return $("<span>").text(title)[0]; }));
			$("#graph-meta").empty().append([
				<?=json_encode(config_get_path('system/hostname') . '.' . config_get_path('system/domain'), JSON_HEX_TAG | JSON_HEX_AMP)?>,
				"Time Period: " + request.period,
				"Resolution: " + (stepLookup[graph.step] || graph.step + " Seconds"),
				"Last Updated: " + format_time(Number(json[0].last_updated) / 1000)
			].map(function(item) { return $("<span>").text(item)[0]; }));
			build_legend();
			build_plot();
			show_summary();
		}, failed);
	}

	function show_summary() {
		$("#summary tbody").empty().append(graph.series.map(function(series) {
			var samples = series.values.filter(function(value) { return typeof value === "number"; });
			var last = samples[samples.length - 1];
			var row = $("<tr>").append($("<th>").append(swatch(series), document.createTextNode(" " + series.label)));

			[series.min, series.avg, series.max, last, series.ninetyfifth ? percentile(samples, .95) : null].forEach(function(value, column) {
				var cell = $("<td>").appendTo(row);
				if (column === 4 && !series.ninetyfifth) {
					return;
				}
				cell.text(format_value(series, value));
				if (series.unit) {
					cell.append($("<abbr>").attr("title", series.unitName).text(series.unit));
				}
			});

			return row[0];
		}));
	}

	function percentile(samples, share) {
		var sorted = samples.slice().sort(function(a, b) { return a - b; });
		var at = (sorted.length - 1) * share;
		var below = Math.floor(at);

		if (!sorted.length) {
			return null;
		}
		return sorted[below] + (at - below) * ((below + 1 < sorted.length) ? sorted[below + 1] - sorted[below] : 0);
	}

	//The first column is the time in milliseconds since 1970 (UTC), the values are the real ones, also of inverted series.
	$( "#export-graph" ).click(function() {
		var request = current_request();

		if (!request) {
			return;
		}

		fetch_graph(request.options, function(json) {
			var data = align_series(json);
			var quote = function(name) { return /[",\n]/.test(name) ? '"' + name.replace(/"/g, '""') + '"' : name; };
			var lines = [[""].concat(data.series.map(function(series) { return quote(series.label); })).join(",")];

			data.times.forEach(function(time, i) {
				lines.push([Math.round(time * 1000)].concat(data.series.map(function(series) {
					return (typeof series.values[i] === "number") ? series.values[i] : "";
				})).join(","));
			});

			var url = URL.createObjectURL(new Blob([lines.join("\n") + "\n"], {type: "text/csv;charset=utf-8"}));
			var link = $("<a>").attr({href: url, download: "monitoring-" + [request.left, request.right].filter(function(name) { return name !== "null"; }).join("-") + ".csv"}).appendTo("body");
			link[0].click();
			link.remove();
			setTimeout(function() { URL.revokeObjectURL(url); }, 10000);
		}, show_error);
	});

	//The plot follows the size of its box and the colour theme.
	new ResizeObserver(FS.debounce(function() {
		if (graph && plot && plotArea.clientWidth && (plotArea.clientWidth !== plot.width || plotArea.clientHeight !== plot.height)) {
			build_plot();
		}
	}, 60)).observe(plotArea);
	new MutationObserver(function() {
		if (graph && plot && plotArea.clientWidth) {
			build_plot();
		}
	}).observe(document.documentElement, {attributes: true, attributeFilter: ["data-bs-theme"]});

	/***
	**
	** Automatic refresh: waits while the tab is hidden and catches up when it is shown again
	**
	***/

	var refreshInterval = 0;
	var refreshTimer = null;
	var refreshDue = false;

	function start_refresh() {
		clearTimeout(refreshTimer);
		refreshDue = false;
		if (refreshInterval > 0) {
			refreshTimer = setTimeout(function() {
				if (document.hidden) {
					refreshDue = true;
					return;
				}
				draw_graph(true);
				start_refresh();
			}, refreshInterval);
		}
	}

	function stop_refresh() {
		refreshInterval = 0;
		start_refresh();
	}

	document.addEventListener("visibilitychange", function() {
		if (!document.hidden && refreshDue) {
			draw_graph(true);
			start_refresh();
		}
	});

	if (<?=$pconfig['enable'] ? 'true' : 'false'?>) {
		draw_graph();
		refreshInterval = parseInt($("#refresh-interval").val(), 10) || 0;
		start_refresh();
	} else {
		show_error("RRD graphs are not enabled. Enable in the Settings above.");
	}

});
//]]>
</script>

<?php include("foot.inc");
