// StageLog · US-19 (prueba): leer una etiqueta NFC y enviar su UID a la API.
//
// Placa: ESP32-S3 con pantalla de 3,5" (la pantalla aún no se usa).
// Lector: PN532 en modo I2C (revisar los microinterruptores del módulo).
// Conexión al puerto I2C de la placa:
//   PN532 SDA -> IO38     PN532 SCL -> IO39
//   PN532 VCC -> 3V3      PN532 GND -> GND
// Librería (gestor de librerías de Arduino): "Adafruit PN532".

#include <WiFi.h>
#include <HTTPClient.h>
#include <Wire.h>
#include <Adafruit_PN532.h>
#include <time.h>
#include "secretos.h"  // copiar secretos.example.h con este nombre

const int PIN_SDA = 38;
const int PIN_SCL = 39;
const unsigned long PAUSA_MISMA_ETIQUETA_MS = 3000;

// IRQ y RESET no se conectan (-1).
Adafruit_PN532 nfc(-1, -1, &Wire);

String ultimoUid;
unsigned long ultimaLectura = 0;

void conectarWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.print("Conectando a la WiFi");
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_NOMBRE, WIFI_CLAVE);
  unsigned long inicio = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - inicio < 15000) {
    delay(500);
    Serial.print('.');
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println(" conectado, IP " + WiFi.localIP().toString());
  } else {
    Serial.println(" sin conexión");
  }
}

// Fecha y hora en formato ISO 8601. Cadena vacía si aún no hay hora por NTP.
String horaActual() {
  struct tm t;
  if (!getLocalTime(&t, 100)) return "";
  char texto[30];
  strftime(texto, sizeof(texto), "%Y-%m-%dT%H:%M:%S%z", &t);
  return String(texto);
}

void enviarLectura(const String &uid) {
  conectarWifi();
  if (WiFi.status() != WL_CONNECTED) {
    // La cola sin conexión (US-25) llega en una entrega posterior.
    Serial.println("No se envía: no hay WiFi");
    return;
  }
  String cuerpo = "{\"uid\":\"" + uid + "\"";
  String hora = horaActual();
  if (hora.length() > 0) cuerpo += ",\"leido_en\":\"" + hora + "\"";
  cuerpo += "}";

  HTTPClient http;
  http.setTimeout(5000);
  http.begin(String(API_URL) + "/lecturas");
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + API_TOKEN);
  int codigo = http.POST(cuerpo);
  if (codigo > 0) {
    Serial.printf("HTTP %d: %s\n", codigo, http.getString().c_str());
  } else {
    Serial.println("Error de conexión: " + http.errorToString(codigo));
  }
  http.end();
}

void setup() {
  Serial.begin(115200);
  delay(1000);
  Serial.println("StageLog · lector NFC");

  Wire.begin(PIN_SDA, PIN_SCL);
  nfc.begin();
  if (!nfc.getFirmwareVersion()) {
    Serial.println("No se encuentra el PN532. Revisa cables y modo I2C.");
    while (true) delay(1000);
  }
  nfc.SAMConfig();

  conectarWifi();
  // Hora de España peninsular, con cambio de horario automático.
  configTzTime("CET-1CEST,M3.5.0,M10.5.0/3", "pool.ntp.org");
  Serial.println("Acerca una etiqueta...");
}

void loop() {
  uint8_t bytes[10];
  uint8_t longitud = 0;
  if (!nfc.readPassiveTargetID(PN532_MIFARE_ISO14443A, bytes, &longitud, 500)) {
    return;
  }
  String uid;
  for (uint8_t i = 0; i < longitud; i++) {
    if (bytes[i] < 0x10) uid += '0';
    uid += String(bytes[i], HEX);
  }
  uid.toUpperCase();

  // Evita repetir el envío mientras la etiqueta sigue apoyada.
  if (uid == ultimoUid && millis() - ultimaLectura < PAUSA_MISMA_ETIQUETA_MS) {
    ultimaLectura = millis();
    return;
  }
  ultimoUid = uid;
  ultimaLectura = millis();
  Serial.println("Etiqueta leída: " + uid);
  enviarLectura(uid);
}
