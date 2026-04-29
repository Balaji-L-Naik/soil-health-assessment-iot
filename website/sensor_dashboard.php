/*
# Filename:         sensor_dashboard.php
# Functions:        Anonymous Callback Function (mapped to 'sensor_dashboard' shortcode)
# Global variables: None
*/

add_shortcode('sensor_dashboard', function() {
    /*
    Purpose:
    ---
    Connects to the agricultural database to fetch the most recent and historical sensor readings.
    Evaluates these readings against defined thresholds to determine actuator states (Fan, Pump, Lights)
    and renders an interactive HTML/JS dashboard using Chart.js.

    Input Arguments:
    ---
    None

    Returns:
    ---
    html_output :  [ string ]
        The complete HTML, CSS, and JavaScript payload representing the dashboard front-end.

    Example call:
    ---
    [sensor_dashboard] (Used within the WordPress editor to render the output)
    */

    // 1. Connect to Database
    # $mydb: WordPress database connection object targeting the custom PBL_Sensors database
    $mydb = new wpdb('user', 'pass', 'table_name', 'localhost');
    if (!empty($mydb->error)) return '<p>Database connection error.</p>';

    // 2. Fetch Latest Reading
    # $latest: Object containing the single most recent row of sensor data
    $latest = $mydb->get_row("SELECT * FROM soil_nutrient_data ORDER BY timestamp DESC LIMIT 1");
    if (!$latest) return '<p>No agricultural data recorded yet.</p>';

    // --- Configurable Thresholds for Sensors & Actuators ---
    # $npk_threshold: Configurable minimum acceptable baseline level for NPK charting
    $npk_threshold = 100; 
    
    # $ph_optimal_min: Minimum optimal soil pH value
    $ph_optimal_min = 6.0; 
    # $ph_optimal_max: Maximum optimal soil pH value
    $ph_optimal_max = 7.5;

    // ACTUATOR THRESHOLDS
    # $temp_max_threshold: Maximum air temperature threshold before triggering the cooling fan
    $temp_max_threshold = 25.0;    // If Air Temp > 30°C, turn FAN ON
    # $moist_min_threshold: Minimum soil moisture threshold before triggering the irrigation pump
    $moist_min_threshold = 35.0;   // If Soil Moisture < 30%, turn PUMP ON
    # $lux_min_threshold: Minimum light intensity threshold before triggering the grow lights
    $lux_min_threshold = 300;    // If Lux < 10000, turn LIGHTS ON

    // Format Lux with commas (e.g. 45200 -> 45,200)
    # $formatted_lux: String containing the lux value cleanly formatted with thousands separators
    $formatted_lux = number_format($latest->lux);

    // 3. Fetch Historical Data (24 points for the line charts)
    # $history: Array of objects containing the last 24 sensor records for timeline charting
    $history = $mydb->get_results("SELECT * FROM soil_nutrient_data ORDER BY timestamp DESC LIMIT 24");
    
    # Reverse the array so the oldest records appear first chronologically on the chart X-axis
    $history = array_reverse($history);

    # $labels: Array storing formatted timestamp labels for the charts' x-axis
    # $moisture_data: Array storing historical soil moisture percentage values
    # $temp_data: Array storing historical air temperature values
    # $n_data: Array storing historical Nitrogen values
    # $p_data: Array storing historical Phosphorus values
    # $k_data: Array storing historical Potassium values
    $labels = []; $moisture_data = []; $temp_data = []; $n_data = []; $p_data = []; $k_data = [];
    foreach ($history as $row) {
        $labels[] = date('H:i', strtotime($row->timestamp));
        $moisture_data[] = $row->soil_moist;
        $temp_data[] = $row->air_temp;
        $n_data[] = $row->nitrogen;
        $p_data[] = $row->phosphorus;
        $k_data[] = $row->potassium;
    }

    // Determine Timestamp
    # $db_time: Unix timestamp of the latest database reading
    $db_time = strtotime($latest->timestamp);
    # $now: Current Unix timestamp of the server
    $now = current_time('timestamp');
    # $diff: Time difference in seconds between current time and the database reading time
    $diff = max(0, $now - $db_time);

    # $updated_text: Human-readable string representing how long ago the data was captured
    if ($diff < 60) { $updated_text = "Just Now"; } 
    elseif ($diff < 3600) { $mins = floor($diff / 60); $updated_text = $mins . " minute" . ($mins > 1 ? "s" : "") . " ago"; } 
    elseif ($diff < 86400) { $hours = floor($diff / 3600); $updated_text = $hours . " hour" . ($hours > 1 ? "s" : "") . " ago"; } 
    else { $days = floor($diff / 86400); $updated_text = $days . " day" . ($days > 1 ? "s" : "") . " ago"; }

    // --- Logic for Actuator States & Warnings ---
    
    // 1. Ventilation Fan Logic (Based on Air Temperature)
    if ($latest->air_temp > $temp_max_threshold) {
        # $fan_status: String representing the ON/OFF state of the ventilation fan
        $fan_status = "ON";
        # $fan_color: Hex color code matching the current fan state (Red for active warning)
        $fan_color = "#ef4444"; // Red
        # $fan_msg: Display message indicating current fan operational state
        $fan_msg = "Warning: High Temp. Cooling Active.";
    } else {
        $fan_status = "OFF";
        $fan_color = "#4ade80"; // Green
        $fan_msg = "Temperature Optimal.";
    }

    // 2. Water Pump Logic (Based on Soil Moisture)
    if ($latest->soil_moist < $moist_min_threshold) {
        # $pump_status: String representing the ON/OFF state of the water pump
        $pump_status = "ON";
        # $pump_color: Hex color code matching the current pump state (Blue for irrigation)
        $pump_color = "#38bdf8"; // Blue
        # $pump_msg: Display message indicating current pump operational state
        $pump_msg = "Warning: Low Moisture. Irrigating.";
        
        // Main banner logic override
        # $status_color: CSS text color for the global status banner
        # $status_bg: CSS background color for the global status banner
        # $status_border: CSS border color for the global status banner
        # $status_text: Main system warning message for the dashboard
        # $status_icon: Icon element displayed inside the global status banner
        # $moisture_label: Text label describing current moisture severity
        $status_color = '#fbbf24'; $status_bg = 'rgba(251, 191, 36, 0.05)'; $status_border = '#fbbf24';
        $status_text = 'Action Required: Soil Moisture Low. Pump initiated.';
        $status_icon = '⚠️'; $moisture_label = 'LOW';
    } else {
        $pump_status = "OFF";
        $pump_color = "#4ade80"; // Green
        $pump_msg = "Moisture Optimal.";
        
        // Main banner logic default
        $status_color = '#4ade80'; $status_bg = 'rgba(74, 222, 128, 0.05)'; $status_border = '#2d5a40';
        $status_text = 'Optimal Conditions – All parameters within healthy range.';
        $status_icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="24" height="24" rx="4" fill="#4ade80"/><path d="M7 12.5L10.5 16L17 8" stroke="#0f1714" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $moisture_label = 'OPTIMAL';
    }

    // 3. Grow Light Logic (Based on Light Intensity)
    if ($latest->lux < $lux_min_threshold) {
        # $light_status: String representing the ON/OFF state of the grow lights
        $light_status = "ON";
        # $light_color: Hex color code matching the current lighting state (Amber for warning)
        $light_color = "#fbbf24"; // Amber
        # $light_msg: Display message indicating current grow light operational state
        $light_msg = "Warning: Low Light. Grow Lights Active.";
    } else {
        $light_status = "OFF";
        $light_color = "#4ade80"; // Green
        $light_msg = "Light Intensity Optimal.";
    }

    // Logic for pH Status
    if ($latest->ph < $ph_optimal_min) {
        # $ph_status: Descriptive string of the soil's acidity/alkalinity
        # $ph_color: Hex color representing the safety of the current pH level
        $ph_status = "ACIDIC"; $ph_color = "#fbbf24"; 
    } elseif ($latest->ph > $ph_optimal_max) {
        $ph_status = "ALKALINE"; $ph_color = "#fbbf24"; 
    } else {
        $ph_status = "OPTIMAL"; $ph_color = "#4ade80"; 
    }

    // --- 4. FRONT END ---
    # Start output buffering to capture the HTML string
    ob_start(); ?>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .sf-dashboard { background-color: #0f1714; color: #e2e8f0; font-family: 'JetBrains Mono', 'Segoe UI', monospace, sans-serif; padding: 40px 5%; box-sizing: border-box; width: 100%; min-height: 100vh; }
        .pbl-title { text-align: center; color: #ffffff; font-size: 36px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; margin-top: 0; margin-bottom: 40px; padding-bottom: 20px; border-bottom: 1px solid #1a3a2a; }
        .sf-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 30px; }
        .sf-header-left { display: flex; flex-direction: column; }
        .sf-main-title { color: #4ade80; font-family: 'JetBrains Mono', monospace; font-size: 28px; font-weight: bold; margin: 0 0 8px 0; display: flex; align-items: center; gap: 10px; }
        .sf-subtitle { color: #94a3b8; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 15px; margin: 0; }
        .sf-header-right { display: flex; align-items: center; gap: 10px; color: #4ade80; font-family: 'JetBrains Mono', monospace; font-size: 14px; margin-top: 5px; }
        .status-dot { width: 12px; height: 12px; background-color: #4ade80; border-radius: 50%; display: inline-block; box-shadow: 0 0 8px rgba(74, 222, 128, 0.6); }

        .sf-banner { background-color: <?php echo $status_bg; ?>; border: 1px solid <?php echo $status_border; ?>; color: <?php echo $status_color; ?>; padding: 16px 20px; border-radius: 8px; margin-bottom: 20px; font-family: 'JetBrains Mono', monospace; font-size: 15px; display: flex; align-items: center; gap: 12px; }
        .sf-banner-icon { display: flex; align-items: center; justify-content: center; }

        /* --- Actuators Row --- */
        .sf-actuator-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 20px; }
        @media (max-width: 768px) { .sf-actuator-row { grid-template-columns: 1fr; } }
        
        .sf-actuator-card { background-color: #111c18; border: 1px solid #1a3a2a; border-radius: 8px; padding: 16px; display: flex; flex-direction: column; gap: 8px; }
        .act-header { display: flex; justify-content: space-between; align-items: center; }
        .act-title { color: #e2e8f0; font-family: 'Segoe UI', sans-serif; font-weight: bold; font-size: 15px; text-transform: uppercase; letter-spacing: 1px;}
        .act-badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; font-family: 'JetBrains Mono', monospace;}
        .act-msg { font-size: 13px; font-family: 'JetBrains Mono', monospace; margin-top: 4px;}

        /* --- Main Layout --- */
        .sf-top-row { display: grid; grid-template-columns: 1fr 2fr 1fr; gap: 20px; margin-bottom: 20px; }
        @media (max-width: 1024px) { .sf-top-row { grid-template-columns: 1fr; } }

        .sf-card { background-color: #111c18; border: 1px solid #1a3a2a; border-radius: 12px; padding: 24px; display: flex; flex-direction: column; align-items: center; position: relative; }
        .sf-card-title { color: #94a3b8; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; letter-spacing: 1.5px; text-transform: uppercase; margin: 0 0 20px 0; width: 100%; text-align: left; }

        .gauge-container { position: relative; width: 100%; height: 220px; display: flex; justify-content: center; align-items: center; }
        .gauge-text-overlay { position: absolute; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .gauge-text-bottom { position: absolute; bottom: -10px; display: flex; flex-direction: column; align-items: center; width: 100%; }
        
        .gauge-value { font-size: 48px; font-weight: bold; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1; }
        .gauge-percent { font-size: 24px; }
        .gauge-label { font-size: 12px; letter-spacing: 2px; margin-top: 8px; }
        .chart-container { width: 100%; height: 220px; position: relative; }

        .sf-mid-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 20px; }
        @media (max-width: 1024px) { .sf-mid-row { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px) { .sf-mid-row { grid-template-columns: 1fr; } }

        .sf-data-card { background-color: #111c18; border: 1px solid #1a3a2a; border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 16px; }
        .sf-icon-box { width: 52px; height: 52px; border-radius: 12px; display: flex; justify-content: center; align-items: center; flex-shrink: 0; }
        .icon-amber { background-color: rgba(251, 191, 36, 0.08); color: #fbbf24; }
        .icon-blue { background-color: rgba(56, 189, 248, 0.08); color: #38bdf8; }
        .sf-data-info { display: flex; flex-direction: column; }
        .sf-data-title { color: #94a3b8; font-size: 12px; letter-spacing: 1.5px; text-transform: uppercase; margin-bottom: 4px; font-family: 'Segoe UI', Tahoma, sans-serif; }
        .sf-data-value { color: #ffffff; font-size: 28px; font-weight: bold; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1; }
        .sf-data-unit { font-size: 16px; color: #94a3b8; font-weight: normal; margin-left: 2px; }

        .sf-bottom-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 1024px) { .sf-bottom-row { grid-template-columns: 1fr; } }
        .line-chart-container { width: 100%; height: 280px; position: relative; }

        .sf-footer { text-align: right; margin-top: 30px; color: #94a3b8; font-family: 'JetBrains Mono', monospace; font-size: 13px; letter-spacing: 0.5px; }
    </style>

    <div class="sf-dashboard">
        
        <h1 class="pbl-title">Project Based Learning</h1>
        
        <div class="sf-header">
            <div class="sf-header-left">
                <h2 class="sf-main-title">Smart Greenhouse Dashboard</h2>
                <p class="sf-subtitle">Precision Agriculture Monitoring System</p>
            </div>
            <div class="sf-header-right">
                <span class="status-dot"></span> Live &bull; Updated <?php echo $updated_text; ?>
            </div>
        </div>

        <div class="sf-banner">
            <div class="sf-banner-icon"><?php echo $status_icon; ?></div>
            <div><?php echo $status_text; ?></div>
        </div>

        <div class="sf-actuator-row">
            <div class="sf-actuator-card" style="border-left: 4px solid <?php echo $fan_color; ?>;">
                <div class="act-header">
                    <span class="act-title">Ventilation Fan</span>
                    <span class="act-badge" style="background-color: <?php echo $fan_color; ?>20; color: <?php echo $fan_color; ?>;"><?php echo $fan_status; ?></span>
                </div>
                <div class="act-msg" style="color: <?php echo $fan_color; ?>;"><?php echo $fan_msg; ?></div>
            </div>

            <div class="sf-actuator-card" style="border-left: 4px solid <?php echo $pump_color; ?>;">
                <div class="act-header">
                    <span class="act-title">Water Pump</span>
                    <span class="act-badge" style="background-color: <?php echo $pump_color; ?>20; color: <?php echo $pump_color; ?>;"><?php echo $pump_status; ?></span>
                </div>
                <div class="act-msg" style="color: <?php echo $pump_color; ?>;"><?php echo $pump_msg; ?></div>
            </div>

            <div class="sf-actuator-card" style="border-left: 4px solid <?php echo $light_color; ?>;">
                <div class="act-header">
                    <span class="act-title">Grow Lights</span>
                    <span class="act-badge" style="background-color: <?php echo $light_color; ?>20; color: <?php echo $light_color; ?>;"><?php echo $light_status; ?></span>
                </div>
                <div class="act-msg" style="color: <?php echo $light_color; ?>;"><?php echo $light_msg; ?></div>
            </div>
        </div>

        <div class="sf-top-row">
            <div class="sf-card" style="align-items: center;">
                <h3 class="sf-card-title" style="text-align: center;">SOIL MOISTURE</h3>
                <div class="gauge-container">
                    <canvas id="moistureGauge"></canvas>
                    <div class="gauge-text-overlay" style="margin-top: 15px;">
                        <div class="gauge-value" style="color: <?php echo $pump_status == 'ON' ? '#fbbf24' : '#4ade80'; ?>; text-shadow: 0 0 15px <?php echo $pump_status == 'ON' ? '#fbbf24' : '#4ade80'; ?>40;"><?php echo round($latest->soil_moist, 1); ?><span class="gauge-percent">%</span></div>
                        <div class="gauge-label" style="color: <?php echo $pump_status == 'ON' ? '#fbbf24' : '#4ade80'; ?>;"><?php echo $moisture_label; ?></div>
                    </div>
                </div>
            </div>
            
            <div class="sf-card" style="align-items: center;">
                <h3 class="sf-card-title" style="text-align: center;">NPK LEVELS</h3>
                <div class="chart-container">
                    <canvas id="npkChart"></canvas>
                </div>
            </div>

            <div class="sf-card" style="align-items: center;">
                <h3 class="sf-card-title" style="text-align: center;">SOIL PH</h3>
                <div class="gauge-container">
                    <canvas id="phGauge"></canvas>
                    <div class="gauge-text-bottom" style="bottom: -20px;">
                        <div class="gauge-value" style="font-size: 24px; color: <?php echo $ph_color; ?>; text-shadow: 0 0 15px <?php echo $ph_color; ?>40;"><?php echo round($latest->ph, 1); ?></div>
                        <div class="gauge-label" style="color: <?php echo $ph_color; ?>;"><?php echo $ph_status; ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="sf-mid-row">
            <div class="sf-data-card">
                <div class="sf-icon-box icon-amber">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0z"></path></svg>
                </div>
                <div class="sf-data-info">
                    <span class="sf-data-title">Soil Temperature</span>
                    <span class="sf-data-value"><?php echo round($latest->soil_temp, 1); ?><span class="sf-data-unit">°C</span></span>
                </div>
            </div>

            <div class="sf-data-card">
                <div class="sf-icon-box icon-amber">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.59 4.59A2 2 0 1 1 11 8H2"></path><path d="M12.59 19.41A2 2 0 1 0 14 16H2"></path><path d="M17.73 7.73A2.5 2.5 0 1 1 19.5 12H2"></path></svg>
                </div>
                <div class="sf-data-info">
                    <span class="sf-data-title">Air Temperature</span>
                    <span class="sf-data-value"><?php echo round($latest->air_temp, 1); ?><span class="sf-data-unit">°C</span></span>
                </div>
            </div>

            <div class="sf-data-card">
                <div class="sf-icon-box icon-blue">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"></path></svg>
                </div>
                <div class="sf-data-info">
                    <span class="sf-data-title">Humidity</span>
                    <span class="sf-data-value"><?php echo round($latest->air_hum, 1); ?><span class="sf-data-unit">%</span></span>
                </div>
            </div>

            <div class="sf-data-card">
                <div class="sf-icon-box icon-amber">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                </div>
                <div class="sf-data-info">
                    <span class="sf-data-title">Light Intensity</span>
                    <span class="sf-data-value"><?php echo $formatted_lux; ?><span class="sf-data-unit"> lux</span></span>
                </div>
            </div>
        </div>

        <div class="sf-bottom-row">
            <div class="sf-card" style="align-items: flex-start;">
                <h3 class="sf-card-title">24H MOISTURE & TEMPERATURE</h3>
                <div class="line-chart-container">
                    <canvas id="moistureTempChart"></canvas>
                </div>
            </div>
            
            <div class="sf-card" style="align-items: flex-start;">
                <h3 class="sf-card-title">7-DAY NUTRIENT DEPLETION</h3>
                <div class="line-chart-container">
                    <canvas id="nutrientTrendChart"></canvas>
                </div>
            </div>
        </div>

        <div class="sf-footer">
            Robotics &amp; Automation Department &bull; Guide: Dr. Satish Kumar
        </div>

    </div>

    <script>
        // Set foundational font and color settings for all charts
        Chart.defaults.font.family = "'JetBrains Mono', monospace";
        Chart.defaults.color = '#94a3b8';

        // 1. Moisture Dial
        // Instantiates a Chart.js doughnut chart to act as a radial gauge for Moisture
        new Chart(document.getElementById('moistureGauge').getContext('2d'), {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: [<?php echo $latest->soil_moist; ?>, <?php echo 100 - $latest->soil_moist; ?>],
                    backgroundColor: ['<?php echo $pump_status == 'ON' ? '#fbbf24' : '#4ade80'; ?>', '#1a3a2a'],
                    borderWidth: 0, borderRadius: 20
                }]
            },
            options: { circumference: 270, rotation: 225, cutout: '85%', responsive: true, maintainAspectRatio: false, plugins: { tooltip: { enabled: false }, legend: { display: false } } }
        });

        // 2. NPK Baseline Plugin & Chart
        // dottedBaselinePlugin: Custom Chart.js extension to natively draw a horizontal threshold line
        const dottedBaselinePlugin = {
            id: 'dottedBaseline',
            beforeDraw: chart => {
                const ctx = chart.ctx; const yAxis = chart.scales.y; const xAxis = chart.scales.x;
                const yPos = yAxis.getPixelForValue(<?php echo $npk_threshold; ?>);
                ctx.save(); ctx.beginPath(); ctx.setLineDash([5, 5]); ctx.moveTo(xAxis.left, yPos); ctx.lineTo(xAxis.right, yPos); ctx.lineWidth = 1; ctx.strokeStyle = '#94a3b8'; ctx.stroke();
                const text = 'Baseline'; ctx.font = '12px "JetBrains Mono"'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
                const textWidth = ctx.measureText(text).width; const textX = xAxis.left + (xAxis.right - xAxis.left) / 2;
                ctx.fillStyle = '#111c18'; ctx.fillRect(textX - textWidth/2 - 5, yPos - 10, textWidth + 10, 20);
                ctx.fillStyle = '#94a3b8'; ctx.fillText(text, textX, yPos); ctx.restore();
            }
        };

        // Instantiates a Chart.js bar chart for viewing NPK parameters alongside the custom baseline
        new Chart(document.getElementById('npkChart').getContext('2d'), {
            type: 'bar', plugins: [dottedBaselinePlugin],
            data: {
                labels: ['N', 'P', 'K'],
                datasets: [{ data: [<?php echo $latest->nitrogen; ?>, <?php echo $latest->phosphorus; ?>, <?php echo $latest->potassium; ?>], backgroundColor: ['#4ade80', '#fbbf24', '#38bdf8'], borderRadius: 8, barPercentage: 0.4, categoryPercentage: 0.8 }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { legend: { display: false } }, 
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        max: 300, 
                        grid: { color: 'rgba(26, 58, 42, 0.5)', drawBorder: false }, 
                        border: { display: false } 
                    }, 
                    x: { 
                        grid: { display: false }, 
                        border: { display: true, color: '#2d5a40', width: 2 } 
                    } 
                } 
            }
        });

        // 3. pH Needle Gauge
        // phNeedlePlugin: Custom Chart.js extension to dynamically rotate an indicator needle based on data
        const phNeedlePlugin = {
            id: 'phNeedle',
            afterDatasetDraw(chart) {
                const { ctx, chartArea: { left, right } } = chart;
                const cx = (left + right) / 2;
                const meta = chart.getDatasetMeta(0);
                if (!meta.data[0]) return;
                const cy = meta.data[0].y; 
                const outerRadius = meta.data[0].outerRadius;

                // Dynamically map 0-14 pH scale to polar angles
                const phValue = <?php echo $latest->ph; ?>;
                const angle = Math.PI + (phValue / 14) * Math.PI;

                ctx.save();
                ctx.font = '12px "JetBrains Mono"'; ctx.fillStyle = '#94a3b8'; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
                ctx.fillText('0', cx - outerRadius + 5, cy + 5);
                ctx.fillText('14', cx + outerRadius - 5, cy + 5);
                ctx.textBaseline = 'bottom';
                ctx.fillText('7', cx, cy - outerRadius - 10);

                ctx.translate(cx, cy); ctx.rotate(angle);
                ctx.beginPath(); ctx.moveTo(0, -2); ctx.lineTo(outerRadius - 22, 0); ctx.lineTo(0, 2);  
                ctx.fillStyle = '<?php echo $ph_color; ?>'; ctx.fill();

                ctx.beginPath(); ctx.arc(0, 0, 5, 0, Math.PI * 2); ctx.fill();
                ctx.restore();
            }
        };

        // Instantiates a Chart.js semi-circle doughnut chart mapped as a pH meter
        new Chart(document.getElementById('phGauge').getContext('2d'), {
            type: 'doughnut', plugins: [phNeedlePlugin],
            data: {
                datasets: [{
                    data: [
                        <?php echo $ph_optimal_min; ?>, 
                        <?php echo $ph_optimal_max - $ph_optimal_min; ?>, 
                        <?php echo 14 - $ph_optimal_max; ?>
                    ],
                    backgroundColor: ['#1a3a2a', '#2d5a40', '#1a3a2a'], 
                    borderWidth: 0
                }]
            },
            options: {
                circumference: 180, rotation: 270, cutout: '85%',
                responsive: true, maintainAspectRatio: false,
                layout: { padding: { bottom: 70, top: 15, left: 20, right: 20 } }, 
                plugins: { tooltip: { enabled: false }, legend: { display: false } }
            }
        });

       // 4. Moisture vs Temp Line Chart
       // Instantiates a dual-axis line chart comparing historic moisture and air temperature
        new Chart(document.getElementById('moistureTempChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [
                    { label: 'Moisture %', data: <?php echo json_encode($moisture_data); ?>, borderColor: '#4ade80', backgroundColor: '#4ade80', yAxisID: 'y', tension: 0.4, pointRadius: 0, borderWidth: 2 },
                    { label: 'Air Temp °C', data: <?php echo json_encode($temp_data); ?>, borderColor: '#fbbf24', backgroundColor: '#fbbf24', yAxisID: 'y1', tension: 0.4, pointRadius: 0, borderWidth: 2 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 5, boxHeight: 5, boxPadding: 10, padding: 25, font: { size: 12 } } } },
                scales: {
                    y: { 
                        type: 'linear', position: 'left', min: 0, max: 80,
                        grid: { color: 'rgba(255, 255, 255, 0.05)', tickLength: 0 },
                        border: { display: true, color: '#4ade80', width: 1, dash: [5, 5] },
                        ticks: { color: '#4ade80', stepSize: 20 }
                    },
                    y1: { 
                        type: 'linear', position: 'right', min: 0, max: 36,
                        grid: { drawOnChartArea: false, tickLength: 0 }, 
                        border: { display: true, color: '#fbbf24', width: 1, dash: [5, 5] },
                        ticks: { color: '#fbbf24', stepSize: 9 }
                    },
                    x: {
                        grid: { color: 'rgba(255, 255, 255, 0.05)', borderDash: [5, 5], tickLength: 0 },
                        border: { display: true, color: '#2d5a40' },
                        ticks: { maxTicksLimit: 6 } 
                    }
                }
            }
        });

        // 5. NPK Depletion Trend Chart
        // Instantiates a multi-line chart depicting soil nutrient values over time
        new Chart(document.getElementById('nutrientTrendChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [
                    { label: 'Nitrogen', data: <?php echo json_encode($n_data); ?>, borderColor: '#4ade80', backgroundColor: '#4ade80', tension: 0.2, pointRadius: 4, pointBackgroundColor: '#111c18', pointBorderWidth: 2, borderWidth: 2 },
                    { label: 'Phosphorus', data: <?php echo json_encode($p_data); ?>, borderColor: '#fbbf24', backgroundColor: '#fbbf24', tension: 0.2, pointRadius: 4, pointBackgroundColor: '#111c18', pointBorderWidth: 2, borderWidth: 2 },
                    { label: 'Potassium', data: <?php echo json_encode($k_data); ?>, borderColor: '#38bdf8', backgroundColor: '#38bdf8', tension: 0.2, pointRadius: 4, pointBackgroundColor: '#111c18', pointBorderWidth: 2, borderWidth: 2 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 5, boxHeight: 5, boxPadding: 10, padding: 25, font: { size: 12 } } } },
                scales: {
                    y: {
                        min: 0, max: 300, 
                        grid: { color: 'rgba(255, 255, 255, 0.05)', borderDash: [5, 5], tickLength: 0 },
                        border: { display: true, color: '#94a3b8' },
                        ticks: { stepSize: 50 }
                    },
                    x: {
                        grid: { color: 'rgba(255, 255, 255, 0.05)', borderDash: [5, 5], tickLength: 0 },
                        border: { display: true, color: '#2d5a40' },
                        ticks: { maxTicksLimit: 7 } 
                    }
                }
            }
        });
    </script>
	<script>
    // Refreshes the page automatically every 60 seconds (60000 milliseconds)
    setTimeout(function() {
        window.location.reload(1);
    }, 60000);
</script>

    <?php
    # Return the fully constructed HTML buffer string cleanly
    return ob_get_clean();
});