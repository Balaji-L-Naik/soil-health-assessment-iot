import paho.mqtt.client as mqtt
import json
import csv
from datetime import datetime
import os
import requests

# --- Configuration ---
MQTT_BROKER = "localhost" 
MQTT_TOPIC = "farm/sensors"
CSV_FILE = "soil_nutrient_data.csv"

# Cloud Configuration
WEB_API_URL = "https://balajilax.com/sensor-api.php"
API_KEY = "Enter api key"

# Initialize CSV file with headers if it doesn't exist
if not os.path.isfile(CSV_FILE):
    with open(CSV_FILE, mode='w', newline='') as f:
        writer = csv.writer(f)
        writer.writerow([
            "Timestamp", "Lux", "AirTemp_C", "AirHum_%", 
            "SoilMoist_%", "SoilTemp_C", "pH", "N_mg/kg", "P_mg/kg", "K_mg/kg"
        ])

def on_connect(client, userdata, flags, rc):
    if rc == 0:
        print("Connected to MQTT Broker!")
        client.subscribe(MQTT_TOPIC)
    else:
        print(f"Failed to connect, return code {rc}")

def on_message(client, userdata, msg):
    try:
        # 1. Decode JSON payload
        data = json.loads(msg.payload.decode())
        ts = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
        
        # 2. Prepare row data for CSV
        row = [
            ts,
            data.get("lux", 0),
            data.get("air_temp", 0),
            data.get("air_humid", 0),
            data.get("soil_moist", 0),
            data.get("soil_temp", 0),
            data.get("ph", 0),
            data.get("n", 0),
            data.get("p", 0),
            data.get("k", 0)
        ]
        
        # 3. Append to Local CSV
        with open(CSV_FILE, mode='a', newline='') as f:
            writer = csv.writer(f)
            writer.writerow(row)
            
        print(f"[{ts}] Local CSV Logged: N:{data.get('N')} P:{data.get('P')} K:{data.get('K')}")

        # 4. Prepare JSON payload for Hostinger Web API
        # Mapping your ESP32 keys to the database columns we just created
        web_payload = {
            "api_key": API_KEY,
            "lux": data.get("lux", 0),
            "air_temp": data.get("air_temp", 0),
            "air_hum": data.get("air_humid", 0),
            "soil_moist": data.get("soil_moist", 0),
            "soil_temp": data.get("soil_temp", 0),
            "ph": data.get("ph", 0),
            "nitrogen": data.get("n", 0),
            "phosphorus": data.get("p", 0),
            "potassium": data.get("k", 0)
        }

        # 5. Upload to Hostinger Database
        response = requests.post(WEB_API_URL, json=web_payload, timeout=10)
        print(f"[{ts}] Cloud Upload Status: {response.text}")

    except Exception as e:
        print(f"Error processing message: {e}")

# Setup MQTT Client
client = mqtt.Client()
client.on_connect = on_connect
client.on_message = on_message

print("Starting dual-logging bridge (CSV + Cloud)...")
client.connect(MQTT_BROKER, 1883, 60)
client.loop_forever()