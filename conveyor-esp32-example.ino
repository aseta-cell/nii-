// MASHSTROY Smart Conveyor -> nii-arai-publishhouse.kz/mashstroy.html#live
// ESP32 sends one snapshot every 5 seconds to conveyor-api.php.
// Same keys as the MASHSTROY AI Control app (machine_state.snapshot).
//
// 1. Fill in WIFI_SSID, WIFI_PASS and DEVICE_TOKEN (= "conveyor_token" in
//    config.local.php on the server). Do not commit the real token.
// 2. Replace the read...() functions with your real sensors
//    (INA219 current/voltage, HX711 load, MPU6050 vibration, pressure sensor, DS18B20 temps).
#include <WiFi.h>
#include <HTTPClient.h>

const char* WIFI_SSID    = "YOUR_WIFI";
const char* WIFI_PASS    = "YOUR_PASSWORD";
const char* API_URL      = "https://nii-arai-publishhouse.kz/conveyor-api.php";
const char* DEVICE_TOKEN = "PUT_TOKEN_HERE";
const char* MACHINE_ID   = "MS-CNV-0001";

// ---- sensors: replace with real readings ----
float readBeltSpeed()   { return 0; }  // m/s, Hall sensor / encoder
float readMotorRPM()    { return 0; }  // rpm
float readCurrent()     { return 0; }  // A, INA219/INA226
float readVoltage()     { return 0; }  // V, INA219/INA226
float readLoadKg()      { return 0; }  // kg, HX711
float readAirPressure() { return 0; }  // kPa, air chamber
float readMotorTemp()   { return 0; }  // °C
float readBearing1()    { return 0; }  // °C
float readBearing2()    { return 0; }  // °C
float readVibration()   { return 0; }  // mm/s RMS, MPU6050
float readBeltOffset()  { return 0; }  // mm, + = right
// ----------------------------------------------

const float BELT_LENGTH_M = 3.0; // loaded length of the belt, m
float speedSetpoint = 1.2;   // m/s
unsigned long cycles = 0;
const char* state = "RUNNING"; // RUNNING / PAUSED / STOPPED / WARNING / FAULT / EMERGENCY

void setup() {
  Serial.begin(115200);
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  while (WiFi.status() != WL_CONNECTED) { delay(500); Serial.print("."); }
  Serial.println("\nWi-Fi OK");
}

void loop() {
  if (WiFi.status() == WL_CONNECTED) {
    float speed = readBeltSpeed(), load = readLoadKg();
    String json = String("{\"machine\":\"") + MACHINE_ID + "\",\"state\":\"" + state + "\"" +
      ",\"speed_setpoint\":" + String(speedSetpoint, 2) +
      ",\"cycles\":" + cycles + ",\"uptime_s\":" + (millis() / 1000) +
      ",\"snapshot\":{" +
        "\"beltSpeed\":" + String(speed, 2) +
        ",\"motorRPM\":" + String(readMotorRPM(), 0) +
        ",\"current\":" + String(readCurrent(), 2) +
        ",\"voltage\":" + String(readVoltage(), 1) +
        ",\"load\":" + String(load, 1) +
        ",\"airPressure\":" + String(readAirPressure(), 2) +
        ",\"motorTemperature\":" + String(readMotorTemp(), 1) +
        ",\"bearing1Temperature\":" + String(readBearing1(), 1) +
        ",\"bearing2Temperature\":" + String(readBearing2(), 1) +
        ",\"vibration\":" + String(readVibration(), 2) +
        ",\"beltOffset\":" + String(readBeltOffset(), 1) +
        ",\"throughput\":" + String(load / BELT_LENGTH_M * speed * 3600, 0) +   // kg/h
        ",\"fan1\":1,\"fan2\":1,\"fan3\":1,\"airCushion\":1" +
      "}}";

    HTTPClient http;
    http.begin(API_URL);
    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-Device-Token", DEVICE_TOKEN);
    int code = http.POST(json);
    Serial.printf("POST %d\n", code);
    http.end();
  }
  delay(5000);
}
