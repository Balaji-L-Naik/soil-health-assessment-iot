/*
# Filename:         sensor_database_table.php
# Functions:        Anonymous Callback Function (mapped to 'sensor_database_table' shortcode)
# Global variables: None
*/

add_shortcode('sensor_database_table', function() {
    /*
    Purpose:
    ---
    Connects to the agricultural database to fetch the latest 100 raw telemetry logs.
    Renders these logs into an interactive, styled HTML table and includes a JavaScript 
    polling mechanism to automatically refresh the table data without reloading the page.

    Input Arguments:
    ---
    None

    Returns:
    ---
    html_output :  [ string ]
        The complete HTML, CSS, and JavaScript payload representing the live database table front-end.

    Example call:
    ---
    [sensor_database_table] (Used within the WordPress editor to render the output)
    */

    // 1. Connect to Database
    # $mydb: WordPress database connection object targeting the custom PBL_Sensors database
    $mydb = new wpdb('user', 'pass', 'table_name', 'localhost');
    if (!empty($mydb->error)) return '<p style="color:red;">Database connection error.</p>';

    // 2. Fetch Latest Reading for "Updated" timestamp
    # $latest: Object containing the single most recent row to calculate the last update time
    $latest = $mydb->get_row("SELECT * FROM soil_nutrient_data ORDER BY timestamp DESC LIMIT 1");
    if (!$latest) return '<p style="color:#94a3b8; font-family:monospace;">No agricultural data recorded yet.</p>';

    // 3. Fetch the last 100 Rows for the log table
    # $history: Array of objects containing the last 100 sensor records to populate the log table
    $history = $mydb->get_results("SELECT * FROM soil_nutrient_data ORDER BY timestamp DESC LIMIT 100");

    // Determine Timestamp
    # $db_time: Unix timestamp of the latest database reading
    $db_time = strtotime($latest->timestamp);
    # $now: Current Unix timestamp of the server
    $now = current_time('timestamp');
    # $diff: Time difference in seconds between current time and the database reading time
    $diff = max(0, $now - $db_time);

    # $updated_text: Human-readable string representing how long ago the data was captured
    if ($diff < 60) { $updated_text = "Just Now"; } 
    elseif ($diff < 3600) { $mins = floor($diff / 60); $updated_text = $mins . " min ago"; } 
    elseif ($diff < 86400) { $hours = floor($diff / 3600); $updated_text = $hours . " hr ago"; } 
    else { $days = floor($diff / 86400); $updated_text = $days . " day ago"; }

    // --- 4. FRONT END ---
    # Start output buffering to capture the HTML string
    ob_start(); ?>

    <style>
        /* Base Theme */
        .sf-db-page { 
            background-color: #0f1714; 
            color: #e2e8f0; 
            font-family: 'JetBrains Mono', 'Segoe UI', monospace, sans-serif; 
            padding: 40px 5%; 
            box-sizing: border-box; 
            width: 100%; 
            min-height: 100vh; 
        }
        
        .pbl-title { text-align: center; color: #ffffff; font-size: 36px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; margin-top: 0; margin-bottom: 40px; padding-bottom: 20px; border-bottom: 1px solid #1a3a2a; }
        
        .sf-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 30px; }
        .sf-header-left { display: flex; flex-direction: column; }
        .sf-main-title { color: #ffffff; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 28px; font-weight: bold; margin: 0 0 8px 0; display: flex; align-items: center; gap: 10px; }
        .sf-subtitle { color: #94a3b8; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 15px; margin: 0; }
        .sf-header-right { display: flex; align-items: center; gap: 10px; color: #4ade80; font-family: 'JetBrains Mono', monospace; font-size: 14px; margin-top: 5px; }
        .status-dot { width: 12px; height: 12px; background-color: #4ade80; border-radius: 50%; display: inline-block; box-shadow: 0 0 8px rgba(74, 222, 128, 0.6); animation: pulse 2s infinite; }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(74, 222, 128, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(74, 222, 128, 0); }
            100% { box-shadow: 0 0 0 0 rgba(74, 222, 128, 0); }
        }

        /* --- Table Specific CSS --- */
        .sf-table-card {
            background-color: #111c18; 
            border: 1px solid #1a3a2a; 
            border-radius: 12px; 
            padding: 0; 
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5);
        }

        .sf-table-wrapper {
            width: 100%;
            max-height: 65vh; 
            overflow-y: auto;
            overflow-x: auto;
        }

        /* Custom Scrollbar */
        .sf-table-wrapper::-webkit-scrollbar { width: 8px; height: 8px; }
        .sf-table-wrapper::-webkit-scrollbar-track { background: #0f1714; }
        .sf-table-wrapper::-webkit-scrollbar-thumb { background: #2d5a40; border-radius: 4px; }
        .sf-table-wrapper::-webkit-scrollbar-thumb:hover { background: #4ade80; }

        .sf-data-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right; 
            font-size: 14px;
        }

        .sf-data-table th, .sf-data-table td {
            padding: 12px 16px;
            white-space: nowrap;
        }

        .sf-data-table th {
            background-color: #1a3a2a;
            color: #94a3b8;
            font-family: 'Segoe UI', Tahoma, sans-serif;
            font-size: 12px;
            letter-spacing: 1px;
            text-transform: uppercase;
            position: sticky;
            top: 0; 
            z-index: 10;
            border-bottom: 2px solid #2d5a40;
        }

        .sf-data-table th:nth-child(1), .sf-data-table td:nth-child(1),
        .sf-data-table th:nth-child(2), .sf-data-table td:nth-child(2) {
            text-align: left;
        }

        .sf-data-table td {
            border-bottom: 1px solid #1a3a2a;
            color: #e2e8f0;
        }

        .sf-data-table tbody tr:hover {
            background-color: rgba(74, 222, 128, 0.05);
        }

        /* --- Grouped Column Color Coding --- */
        .col-id { color: #94a3b8 !important; }
        .col-time { color: #ffffff !important; font-weight: bold; }
        
        .col-yellow { color: #facc15 !important; } /* Lux */
        .col-blue { color: #38bdf8 !important; }   /* Air Temp, Air Hum */
        .col-green { color: #4ade80 !important; }  /* Soil Moist, Soil Temp */
        .col-purple { color: #c084fc !important; } /* pH, N, P, K */
        
        .sf-footer {
            text-align: right;
            margin-top: 30px;
            color: #94a3b8;
            font-family: 'JetBrains Mono', monospace;
            font-size: 13px;
            letter-spacing: 0.5px;
        }
    </style>

    <div class="sf-db-page">
        <h1 class="pbl-title">Project Based Learning</h1>
        
        <div class="sf-header">
            <div class="sf-header-left">
                <h2 class="sf-main-title">Raw Telemetry Logs</h2>
                <p class="sf-subtitle">Live MySQL Database Stream (soil_nutrient_data)</p>
            </div>
            <div class="sf-header-right" id="live-status">
                <span class="status-dot"></span> Live &bull; Updated <?php echo $updated_text; ?>
            </div>
        </div>

        <div class="sf-table-card" id="table-auto-refresh">
            <div class="sf-table-wrapper">
                <table class="sf-data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Timestamp</th>
                            <th>Lux</th>
                            <th>Air Temp (°C)</th>
                            <th>Air Hum (%)</th>
                            <th>Soil Moist (%)</th>
                            <th>Soil Temp (°C)</th>
                            <th>pH</th>
                            <th>N (mg/kg)</th>
                            <th>P (mg/kg)</th>
                            <th>K (mg/kg)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td class="col-id"><?php echo $row->id; ?></td>
                                <td class="col-time"><?php echo date('Y-m-d H:i:s', strtotime($row->timestamp)); ?></td>
                                <td class="col-yellow"><?php echo number_format($row->lux, 1); ?></td>
                                <td class="col-blue"><?php echo number_format($row->air_temp, 2); ?></td>
                                <td class="col-blue"><?php echo number_format($row->air_hum, 2); ?></td>
                                <td class="col-green"><?php echo number_format($row->soil_moist, 2); ?></td>
                                <td class="col-green"><?php echo number_format($row->soil_temp, 3); ?></td>
                                <td class="col-purple"><?php echo number_format($row->ph, 2); ?></td>
                                <td class="col-purple"><?php echo $row->nitrogen; ?></td>
                                <td class="col-purple"><?php echo $row->phosphorus; ?></td>
                                <td class="col-purple"><?php echo $row->potassium; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="sf-footer">
            Robotics &amp; Automation Department &bull; Guide: Dr. Satish Kumar
        </div>

    </div>

    <script>
        // Sets up a polling mechanism to fetch the latest table data every 5 seconds
        setInterval(function() {
            // Fetches the current page URL silently in the background
            fetch(window.location.href)
                .then(response => response.text())
                .then(html => {
                    // parser: DOMParser instance to parse the fetched HTML string
                    const parser = new DOMParser();
                    
                    // doc: Parsed HTML document object from the fetched text
                    const doc = parser.parseFromString(html, 'text/html');
                    
                    // newTable: Extracted inner HTML of the updated table component
                    const newTable = doc.querySelector('#table-auto-refresh').innerHTML;
                    
                    // newStatus: Extracted inner HTML of the updated live status indicator
                    const newStatus = doc.querySelector('#live-status').innerHTML;
                    
                    // Replaces the current DOM elements with the freshly fetched data
                    document.querySelector('#table-auto-refresh').innerHTML = newTable;
                    document.querySelector('#live-status').innerHTML = newStatus;
                })
                .catch(error => console.log('Error fetching live DB updates:', error));
        }, 5000); 
    </script>

    <?php
    # Return the fully constructed HTML buffer string cleanly
    return ob_get_clean();
});