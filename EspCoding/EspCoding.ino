#include <WiFi.h>
#include <WebServer.h>
#include <ArduinoJson.h>
#include <LiquidCrystal_I2C.h>
#include <ESP32Servo.h>

// === KONFIGURASI WIFI ===
const char* ssid = "iot_testing";
const char* password = "12345678";

// === OBJEK SERVER ===
WebServer server(80);

// === PIN KOMPONEN ===
#define LED_BIRU   33
#define LED_KUNING 32
#define LED_MERAH  25
#define BUZZER     14
#define SERVO_PIN  12
#define SDA_PIN    26
#define SCL_PIN    27

Servo gateServo;

// === LCD I2C ===
LiquidCrystal_I2C lcd(0x27, 16, 2);

// === TIMER UNTUK RESET ===
unsigned long lastActionTime = 0;
bool isActive = false;

// ======== BUZZER NON-BLOCKING (TANPA TONE) ========
unsigned long buzzerStart = 0;
bool buzzerActive = false;
int buzzerPattern = 0;   // 1=success, 2=fail, 3=notify
int buzzerStep = 0;

void startBuzzer(int pattern) {
  buzzerPattern = pattern;
  buzzerStep = 0;
  buzzerActive = true;
  buzzerStart = millis();
}

void handleBuzzer() {
  if (!buzzerActive) return;
  unsigned long now = millis();

  // Pola sukses: beep dua kali cepat
  if (buzzerPattern == 1) {
    if (buzzerStep == 0) {
      digitalWrite(BUZZER, HIGH);
      buzzerStep = 1;
      buzzerStart = now;
    } else if (buzzerStep == 1 && now - buzzerStart >= 200) {
      digitalWrite(BUZZER, LOW);
      buzzerStep = 2;
      buzzerStart = now;
    } else if (buzzerStep == 2 && now - buzzerStart >= 100) {
      digitalWrite(BUZZER, HIGH);
      buzzerStep = 3;
      buzzerStart = now;
    } else if (buzzerStep == 3 && now - buzzerStart >= 200) {
      digitalWrite(BUZZER, LOW);
      buzzerActive = false;
    }
  }

  // Pola gagal: dua beep panjang
  else if (buzzerPattern == 2) {
    if (buzzerStep == 0) {
      digitalWrite(BUZZER, HIGH);
      buzzerStep = 1;
      buzzerStart = now;
    } else if (buzzerStep == 1 && now - buzzerStart >= 300) {
      digitalWrite(BUZZER, LOW);
      buzzerStep = 2;
      buzzerStart = now;
    } else if (buzzerStep == 2 && now - buzzerStart >= 120) {
      digitalWrite(BUZZER, HIGH);
      buzzerStep = 3;
      buzzerStart = now;
    } else if (buzzerStep == 3 && now - buzzerStart >= 300) {
      digitalWrite(BUZZER, LOW);
      buzzerActive = false;
    }
  }

  // Pola notifikasi tunggal
  else if (buzzerPattern == 3) {
    if (buzzerStep == 0) {
      digitalWrite(BUZZER, HIGH);
      buzzerStep = 1;
      buzzerStart = now;
    } else if (buzzerStep == 1 && now - buzzerStart >= 150) {
      digitalWrite(BUZZER, LOW);
      buzzerActive = false;
    }
  }
}

// === FUNGSI RESET DISPLAY ===
void resetDisplay() {
  digitalWrite(LED_BIRU, LOW);
  digitalWrite(LED_KUNING, HIGH);
  digitalWrite(LED_MERAH, HIGH);
  gateServo.write(0);
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("Menunggu Data...");
  lcd.setCursor(0, 1);
  lcd.print("Kuning & Merah ON");
  isActive = false;
}

// === FUNGSI TAMPILKAN DATA DARI LARAVEL ===
void handleIoTData() {
  if (!server.hasArg("plain")) {
    server.send(400, "application/json", "{\"message\":\"Bad Request\"}");
    return;
  }

  String body = server.arg("plain");
  Serial.println("=== Data dari Laravel ===");
  Serial.println(body);

  StaticJsonDocument<1024> doc;
  DeserializationError error = deserializeJson(doc, body);
  if (error) {
    Serial.println("JSON Error: " + String(error.c_str()));
    server.send(400, "application/json", "{\"message\":\"JSON Invalid\"}");
    return;
  }

  String order_id = doc["order_id"] | "";
  String nama = doc["buyer_name"] | "";
  String payment_type = doc["payment_type"] | "";
  String status = doc["status"] | "";
  String total = String(doc["gross_amount"].as<int>());

  Serial.println("Order ID   : " + order_id);
  Serial.println("Nama       : " + nama);
  Serial.println("Total      : " + total);
  Serial.println("Payment    : " + payment_type);
  Serial.println("Status     : " + status);

  lcd.clear();

  if (status == "settlement" || status == "capture" || status == "200" || status == "201") {
    digitalWrite(LED_BIRU, HIGH);
    digitalWrite(LED_KUNING, HIGH);
    digitalWrite(LED_MERAH, LOW);
    lcd.setCursor(0, 0);
    lcd.print("Pembayaran OK");
    lcd.setCursor(0, 1);
    lcd.print(nama.substring(0, 8) + " Rp" + total);
    gateServo.write(90);
    startBuzzer(1); // ✅ non-blocking success beep
    Serial.println("✅ Pembayaran berhasil - gate dibuka");
  } 
  else if (status == "pending") {
    digitalWrite(LED_KUNING, HIGH);
    digitalWrite(LED_MERAH, LOW);
    lcd.setCursor(0, 0);
    lcd.print("Menunggu Bayar");
    lcd.setCursor(0, 1);
    lcd.print(payment_type.substring(0, 10));
    gateServo.write(0);
    startBuzzer(3); // ✅ beep tunggal notifikasi
    Serial.println("⌛ Pembayaran pending");
  } 
  else if (status == "expire" || status == "deny" || status == "cancel" || status == "400") {
    digitalWrite(LED_MERAH, HIGH);
    lcd.setCursor(0, 0);
    lcd.print("Pembayaran Gagal");
    lcd.setCursor(0, 1);
    lcd.print(nama.substring(0, 10));
    gateServo.write(0);
    startBuzzer(2); // ✅ gagal
    Serial.println("❌ Pembayaran gagal - gate tetap tertutup");
  } 
  else {
    lcd.setCursor(0, 0);
    lcd.print("Status tidak dikenali");
    lcd.setCursor(0, 1);
    lcd.print("Kode: " + status);
    Serial.println("⚠️ Status tidak dikenali: " + status);
  }

  isActive = true;
  lastActionTime = millis();

  server.send(200, "application/json", "{\"message\":\"Data diterima & ditampilkan\"}");
}

// === SETUP ===
void setup() {
  Wire.begin(SDA_PIN, SCL_PIN);
  Serial.begin(115200);
  lcd.init();
  lcd.backlight();

  pinMode(LED_BIRU, OUTPUT);
  pinMode(LED_KUNING, OUTPUT);
  pinMode(LED_MERAH, OUTPUT);
  pinMode(BUZZER, OUTPUT);
  digitalWrite(BUZZER, LOW);

  // Konfigurasi servo
  ESP32PWM::allocateTimer(0);
  gateServo.setPeriodHertz(50);
  gateServo.attach(SERVO_PIN, 1000, 2400);
  gateServo.write(0); // posisi awal

  // Koneksi WiFi
  lcd.setCursor(0, 0);
  lcd.print("Menghubungkan...");
  WiFi.begin(ssid, password);
  while (WiFi.status() != WL_CONNECTED) {
    delay(400);
    Serial.print(".");
  }

  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("WiFi OK:");
  lcd.setCursor(0, 1);
  lcd.print(WiFi.localIP().toString());
  Serial.println();
  Serial.print("WiFi Terhubung! IP: ");
  Serial.println(WiFi.localIP());

  // Default mode
  resetDisplay();

  // Jalankan server
  server.on("/iot/data", HTTP_POST, handleIoTData);
  server.begin();
  Serial.println("Server siap menerima data...");
}

// === LOOP ===
void loop() {
  server.handleClient();
  handleBuzzer(); 

  // Reset otomatis setelah 7 detik
  if (isActive && (millis() - lastActionTime > 7000)) {
    resetDisplay();
  }
}

