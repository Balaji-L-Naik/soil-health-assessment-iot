#include <WiFi.h>
#include <PubSubClient.h>
#include <Wire.h>
#include <AHT10.h>
#include <BH1750.h>

// --- Network Configuration ---
const char* ssid = "CONNECT AND DIE";
const char* password = "nfdq5490";
const char* mqtt_server = "10.151.201.2"; 
const int mqtt_port = 1883;

// --- Actuator Pins ---
#define FAN_PIN 13  
#define PUMP_PIN 14
#define LIGHT_PIN 26

// --- Greenhouse Thresholds ---
const float TEMP_THRESHOLD = 25.0;     // Turn on fan if Air Temp > 30°C
const float MOISTURE_THRESHOLD =40.0; // Turn on pump if Soil Moisture < 40%
const float LUX_THRESHOLD = 300.0;     // Turn on lights if Lux < 2000

// --- Sensor Objects & Pins ---
#define RXD2 17
#define TXD2 16
HardwareSerial rs485(1);

AHT10 myAHT10(AHT10_ADDRESS_0X38);
BH1750 lightMeter;
WiFiClient espClient;
PubSubClient client(espClient);

// --- State Tracking ---
bool isFanOn = false;
bool isPumpOn = false;
bool isLightOn = false;

// --- Timers (For Non-Blocking Logic) ---
unsigned long lastControlRun = 0;
unsigned long lastReconnectAttempt = 0;

byte queryData[] = {0x01, 0x03, 0x00, 0x00, 0x00, 0x07, 0x04, 0x08};
byte buffer[30];

void setup() {
  Serial.begin(115200);
  Wire.begin(); 
  
  // 1. Initialize Actuators IMMEDIATELY
  pinMode(FAN_PIN, OUTPUT);
  pinMode(PUMP_PIN, OUTPUT);
  pinMode(LIGHT_PIN, OUTPUT);

  digitalWrite(FAN_PIN, HIGH);
  digitalWrite(PUMP_PIN, HIGH);
  digitalWrite(LIGHT_PIN, HIGH);

  // 2. Initialize RS485 exactly as per your reference
  rs485.begin(4800, SERIAL_8N1, RXD2, TXD2);
  Serial.println("Soil Sensor Starting...");

  // 3. Initialize I2C Sensors
  if (myAHT10.begin() != true) Serial.println("AHT10 Fail");
  if (!lightMeter.begin()) Serial.println("BH1750 Fail");

  // 4. Start Wi-Fi (Non-Blocking)
  Serial.println("Starting Wi-Fi connection in background...");
  WiFi.begin(ssid, password);
  client.setServer(mqtt_server, mqtt_port);
  
  Serial.println("=========================================");
  Serial.println("LOCAL GREENHOUSE CONTROL SYSTEM ACTIVE.");
  Serial.println("=========================================");
}

void loop() {
  unsigned long now = millis();

  // --- NON-BLOCKING NETWORK MANAGEMENT ---
  if (!client.connected()) {
    if (now - lastReconnectAttempt > 5000) {
      lastReconnectAttempt = now;
      if (WiFi.status() == WL_CONNECTED) {
        if (client.connect("ESP32_Greenhouse_Node")) {
          Serial.println("\n[Network] MQTT Connected!");
        }
      }
    }
  } else {
    client.loop(); 
  }

  // --- LOCAL SENSOR & ACTUATION LOOP ---
  if (now - lastControlRun > 10000) {
    lastControlRun = now;

    // 1. Read Air Sensors
    float airTemp = myAHT10.readTemperature();
    float airHumid = myAHT10.readHumidity();
    float lux = lightMeter.readLightLevel();

    // 2. Read Soil Sensor (Your exact reference logic)
    rs485.write(queryData, sizeof(queryData));
    rs485.flush();
    delay(300);

    int len = 0;
    while(rs485.available()) {
      buffer[len++] = rs485.read();
    }

    float soilMoist = 0, soilTemp = 0, ph = 0;
    int n = 0, p = 0, k = 0;
    bool soilValid = false;

    if(len >= 19) {
      soilMoist = ((buffer[3] << 8) | buffer[4]) / 10.0;
      soilTemp = ((buffer[5] << 8) | buffer[6]) / 10.0;
      ph = ((buffer[9] << 8) | buffer[10]) / 10.0;
      n = (buffer[11] << 8) | buffer[12];
      p = (buffer[13] << 8) | buffer[14];
      k = (buffer[15] << 8) | buffer[16];
      soilValid = true;
    }

    // --- 3. PRINT LOCAL READINGS TO SERIAL MONITOR ---
    Serial.println("\n--- Live Local Data ---");
    Serial.print("Air Temp:      "); Serial.print(airTemp); Serial.println(" C");
    Serial.print("Air Humid:     "); Serial.print(airHumid); Serial.println(" %");
    Serial.print("Light Level:   "); Serial.print(lux); Serial.println(" lx");
    
    if (soilValid) {
      Serial.print("Soil Moist:    "); Serial.print(soilMoist); Serial.println(" %");
      Serial.print("Soil Temp:     "); Serial.print(soilTemp); Serial.println(" C");
      Serial.print("Soil pH:       "); Serial.println(ph);
      Serial.print("NPK (N/P/K):   "); Serial.print(n); Serial.print("/"); Serial.print(p); Serial.print("/"); Serial.println(k);
    } else {
      Serial.println("Soil Sensor:   No valid response");
    }

    // --- 4. HARDWARE ACTUATION ---
    Serial.println("--- Actuator States ---");
    
    if (airTemp > TEMP_THRESHOLD) {
      digitalWrite(FAN_PIN, LOW);
      isFanOn = true;
      Serial.println("Fan:   ON  (High Temp)");
    } else {
      digitalWrite(FAN_PIN, HIGH);
      isFanOn = false;
      Serial.println("Fan:   OFF");
    }

    if (soilValid && soilMoist < MOISTURE_THRESHOLD && soilMoist > 0.0) { 
      digitalWrite(PUMP_PIN, LOW);
      isPumpOn = true;
      Serial.println("Pump:  ON  (Dry Soil)");
    } else {
      digitalWrite(PUMP_PIN, HIGH);
      isPumpOn = false;
      Serial.println("Pump:  OFF");
    }

    if (lux < LUX_THRESHOLD) {
      digitalWrite(LIGHT_PIN, LOW);
      isLightOn = true;
      Serial.println("Light: ON  (Low Light)");
    } else {
      digitalWrite(LIGHT_PIN, HIGH);
      isLightOn = false;
      Serial.println("Light: OFF");
    }

    // --- 5. NETWORK TELEMETRY ---
    if (client.connected()) {
  String payload = "{";
  payload += "\"soil_moist\":" + String(soilMoist) + ",";
  payload += "\"soil_temp\":" + String(soilTemp) + "3,";
  payload += "\"ph\":" + String(ph) + ",";
  payload += "\"n\":" + String(n) + ",";
  payload += "\"p\":" + String(p) + ",";
  payload += "\"k\":" + String(k) + ",";
  payload += "\"air_temp\":" + String(airTemp) + ",";
  payload += "\"air_humid\":" + String(airHumid) + ",";
  payload += "\"lux\":" + String(lux);
  payload += "}";

      client.publish("farm/sensors", payload.c_str());
      Serial.println("[MQTT] Data Synced to Server.");
    }
    Serial.println("-----------------------------------------");
  }
}