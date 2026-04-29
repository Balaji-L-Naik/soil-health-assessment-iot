import paho.mqtt.client as mqtt
import json
import csv
from datetime import datetime
import os

# --- Configuration ---
MQTT_BROKER = "localhost" 
MQTT_TOPIC = "farm/sensors"
CSV_FILE = "soil_nutrient_data.csv"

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
        # Decode JSON payload
        data = json.loads(msg.payload.decode())
        ts = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
        
        # Prepare row data (matching your ESP32 JSON keys)
        row = [
            ts,
            data.get("lux"),
            data.get("airTemp"),
            data.get("airHum"),
            data.get("soilMoist"),
            data.get("soilTemp"),
            data.get("pH"),
            data.get("N"),
            data.get("P"),
            data.get("K")
        ]
        
        # Append to CSV
        with open(CSV_FILE, mode='a', newline='') as f:
            writer = csv.writer(f)
            writer.writerow(row)
            
        print(f"[{ts}] Logged: N:{data.get('N')} P:{data.get('P')} K:{data.get('K')}")

    except Exception as e:
        print(f"Error processing message: {e}")

# Setup MQTT Client
client = mqtt.Client()
client.on_connect = on_connect
client.on_message = on_message

client.connect(MQTT_BROKER, 1883, 60)
client.loop_forever()