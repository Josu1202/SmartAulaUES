#include <Arduino.h>
#include <Adafruit_PN532.h>
#include <ArduinoJson.h>
#include <HTTPClient.h>
#include <Preferences.h>
#include <SPI.h>
#include <U8g2lib.h>
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <Wire.h>
#include <esp_random.h>
#include <time.h>

#include "TerminalCA.h"
#include "TerminalNdef.h"
#include "src/ricmoo/qrcode.h"

constexpr char Host[] = "https://smartaulaues.duckdns.org";
constexpr char Version[] = "esp32s3-terminal-0.1.3";
constexpr uint8_t Led = 4, Buzzer = 5, Sda = 8, Scl = 9;
constexpr uint8_t Ss = 10, Mosi = 11, Sck = 12, Miso = 13;
constexpr uint32_t CardGap = 650;
constexpr uint32_t MaxResponse = 2048;
using Credential = char[TerminalNdef::CredentialLength + 1];

bool due(uint32_t deadline, uint32_t now = millis()) {
  return static_cast<int32_t>(now - deadline) >= 0;
}

template <size_t N> void assignText(char (&destination)[N], const char *value) {
  snprintf(destination, N, "%s", value);
}

bool lowercaseHex(char c) { return (c >= 'a' && c <= 'f') || (c >= '0' && c <= '9'); }

bool validSecret(const char *text) {
  if (strlen(text) != 64) return false;
  for (const char *p = text; *p; ++p) if (!lowercaseHex(*p)) return false;
  return true;
}

bool validUuid(const char *text) {
  if (strlen(text) != 36) return false;
  for (int i = 0; i < 36; ++i) {
    const bool separator = i == 8 || i == 13 || i == 18 || i == 23;
    if (separator ? text[i] != '-' : !lowercaseHex(text[i])) return false;
  }
  return true;
}

bool validQr(const char *text) {
  if (strlen(text) != 20) return false;
  for (const char *p = text; *p; ++p)
    if (!(*p >= 'A' && *p <= 'Z') && !(*p >= '2' && *p <= '7')) return false;
  return true;
}

void eventUuid(char (&out)[37]) {
  uint8_t b[16];
  esp_fill_random(b, sizeof(b));
  b[6] = (b[6] & 0x0F) | 0x40;
  b[8] = (b[8] & 0x3F) | 0x80;
  snprintf(out, sizeof(out), "%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x",
           b[0], b[1], b[2], b[3], b[4], b[5], b[6], b[7], b[8], b[9], b[10], b[11], b[12], b[13], b[14], b[15]);
}

time_t utc(const char *text) {
  if (strlen(text) < 20 || strlen(text) > 32 || text[strlen(text) - 1] != 'Z') return 0;
  tm date{};
  if (sscanf(text, "%4d-%2d-%2dT%2d:%2d:%2d", &date.tm_year, &date.tm_mon,
             &date.tm_mday, &date.tm_hour, &date.tm_min, &date.tm_sec) != 6) return 0;
  date.tm_year -= 1900;
  date.tm_mon--;
  return mktime(&date); // La terminal mantiene TZ en UTC.
}

uint32_t deadlineFrom(const char *server, const char *expires, uint32_t start, uint32_t limit) {
  const time_t from = utc(server), until = utc(expires);
  if (!from || until <= from) return start;
  const auto seconds = static_cast<uint32_t>(until - from);
  const uint32_t duration = min(seconds, limit) * 1000;
  return start + (duration > 2000 ? duration - 2000 : 0);
}

struct Settings { char ssid[33], password[64], secret[65]; } settings{};
Preferences preferences;
bool configured = false, ntpStarted = false, accessDenied = false;
bool readerReady = false;
uint8_t oledAddress = 0, spiFailures = 0;
uint32_t nextProbe = 0, lastCard = 0;
bool cardPresent = false;
bool inspectTag = false;
uint32_t inspectUntil = 0;

U8G2_SSD1306_128X64_NONAME_F_HW_I2C oled(U8G2_R0, U8X8_PIN_NONE, Scl, Sda);
Adafruit_PN532 reader(Ss, &SPI);

struct Frame { char top[22], bottom[22], qr[21]; uint32_t until; };
QueueHandle_t displayQueue;

void displayTask(void *) {
  Frame current{}, previous{};
  bool previouslyQr = false, first = true;
  for (;;) {
    xQueueReceive(displayQueue, &current, pdMS_TO_TICKS(100));
    const bool qr = current.qr[0] && !due(current.until);
    if (!first && qr == previouslyQr && memcmp(&current, &previous, sizeof(Frame)) == 0) continue;
    first = false;
    previous = current;
    previouslyQr = qr;
    oled.clearBuffer();
    oled.setDrawColor(1);
    if (qr) {
      QRCode symbol;
      uint8_t buffer[64];
      if (qrcode_initText(&symbol, buffer, 1, ECC_MEDIUM, current.qr) == 0 && symbol.size == 21) {
        oled.drawBox(35, 3, 58, 58);
        oled.setDrawColor(0);
        for (uint8_t y = 0; y < 21; ++y)
          for (uint8_t x = 0; x < 21; ++x)
            if (qrcode_getModule(&symbol, x, y)) oled.drawBox(43 + 2 * x, 11 + 2 * y, 2, 2);
      }
    } else {
      oled.setFont(u8g2_font_6x12_tf);
      oled.drawStr(2, 23, current.top);
      oled.drawStr(2, 44, current.bottom);
    }
    oled.sendBuffer();
  }
}

struct Challenge { char token[21]; uint32_t until; } challenge{};
enum class Mode : uint8_t { Idle, Attendance, Write } mode = Mode::Idle;
struct Assignment { char id[37]; uint32_t until; bool nfc, qr; } assignment{};
enum class Phase : uint8_t { Empty, Place, Remove, Retap, Sending };
struct WriteJob {
  Phase phase;
  char id[37], lease[37];
  Credential token;
  uint32_t until;
  uint8_t uid[10], uidLength;
} job{};
enum class Delivery : uint8_t { Empty, Attendance, Confirm, Failure };
struct Pending {
  Delivery kind;
  char path[96], body[240];
  uint32_t next, until, backoff;
} pending{};

uint32_t nextHeartbeat = 0, nextState = 0, nextQr = 0, nextClaim = 0, apiPause = 0;
bool serverReachable = false;
const char *notice = nullptr;
uint32_t noticeUntil = 0;

void tell(const char *text) {
  notice = text;
  noticeUntil = millis() + 1800;
  Serial.println(text);
}

enum class Feedback : uint8_t { Written, Activated, Attendance, Rejected, Test };
struct FeedbackStep { uint16_t duration; bool light, sound; };

constexpr FeedbackStep Written[] = {{75, true, true}, {105, true, false}};
constexpr FeedbackStep Activated[] = {{110, true, true}, {100, false, false}, {110, true, true}, {180, true, false}};
constexpr FeedbackStep Attendance[] = {{185, true, true}, {315, true, false}};
constexpr FeedbackStep Rejected[] = {{65, true, true}, {75, false, false}, {65, true, true}, {75, false, false}, {65, true, true}};
QueueHandle_t feedbackQueue = nullptr;

template <size_t N> void play(const FeedbackStep (&steps)[N]) {
  for (const auto &step : steps) {
    digitalWrite(Led, step.light ? HIGH : LOW);
    digitalWrite(Buzzer, step.sound ? HIGH : LOW);
    vTaskDelay(pdMS_TO_TICKS(step.duration));
  }
  digitalWrite(Led, LOW);
  digitalWrite(Buzzer, LOW);
}

void feedbackTask(void *) {
  for (;;) {
    Feedback feedback;
    if (xQueueReceive(feedbackQueue, &feedback, portMAX_DELAY) != pdTRUE) continue;
    switch (feedback) {
      case Feedback::Written: play(Written); break;
      case Feedback::Activated: play(Activated); break;
      case Feedback::Attendance: play(Attendance); break;
      case Feedback::Rejected: play(Rejected); break;
      case Feedback::Test:
        play(Written);
        vTaskDelay(pdMS_TO_TICKS(400));
        play(Activated);
        vTaskDelay(pdMS_TO_TICKS(400));
        play(Attendance);
        vTaskDelay(pdMS_TO_TICKS(400));
        play(Rejected);
        Serial.println("Prueba de avisos NFC terminada");
        break;
    }
  }
}

void signalFeedback(Feedback feedback) {
  if (feedbackQueue) xQueueOverwrite(feedbackQueue, &feedback);
}

void showStatus() {
  if (!displayQueue) return;
  Frame f{};
  assignText(f.top, "SmartAulaUES");
  const char *detail = "Disponible";
  if (notice && !due(noticeUntil)) detail = notice;
  else if (!configured) detail = readerReady ? "Configura por USB" : "Revisando PN532";
  else if (accessDenied) detail = "Clave invalidada";
  else if (WiFi.status() != WL_CONNECTED) detail = "Conectando Wi-Fi";
  else if (!serverReachable) detail = "Sin conexion HTTPS";
  else if (pending.kind != Delivery::Empty) detail = "Sin confirmar";
  else if (!readerReady && (mode == Mode::Write || assignment.nfc)) detail = "Revisando PN532";
  else if (job.phase == Phase::Remove) detail = "Retira etiqueta";
  else if (job.phase == Phase::Retap) detail = "Verificando: acerca";
  else if (job.phase == Phase::Place || assignment.nfc) detail = "Acerca etiqueta";
  assignText(f.bottom, detail);
  if (challenge.token[0] && !due(challenge.until) && (!notice || due(noticeUntil))) {
    assignText(f.qr, challenge.token);
    f.until = challenge.until;
  }
  xQueueOverwrite(displayQueue, &f);
}

class ResponseBuffer final : public Stream {
public:
  char data[MaxResponse + 1]{};
  size_t used = 0;
  int available() override { return 0; }
  int read() override { return -1; }
  int peek() override { return -1; }
  void flush() override {}
  size_t write(uint8_t byte) override { return write(&byte, 1); }
  size_t write(const uint8_t *bytes, size_t length) override {
    if (length > MaxResponse - used) return 0;
    memcpy(data + used, bytes, length);
    used += length;
    return length;
  }
};

bool canRequest() {
  return configured && !accessDenied && WiFi.status() == WL_CONNECTED &&
         time(nullptr) > 1770000000 && (apiPause == 0 || due(apiPause));
}

int request(const char *path, const char *body, JsonDocument &reply) {
  WiFiClientSecure client;
  client.setCACert(TerminalCa);
  client.setHandshakeTimeout(3);
  HTTPClient http;
  http.setReuse(false);
  http.setConnectTimeout(2200);
  http.setTimeout(2200);
  http.setFollowRedirects(HTTPC_DISABLE_FOLLOW_REDIRECTS);
  if (!http.begin(client, String(Host) + "/api/v1/terminal" + path)) return -1;
  http.addHeader("Accept", "application/json");
  http.addHeader("Authorization", String("Bearer ") + settings.secret);
  if (body) http.addHeader("Content-Type", "application/json");
  int result = body ? http.POST(String(body)) : http.GET();
  if (result >= 200 && result < 300) {
    ResponseBuffer buffer;
    if (http.getSize() > int(MaxResponse) || http.writeToStream(&buffer) < 0 ||
        deserializeJson(reply, buffer.data, buffer.used, DeserializationOption::NestingLimit(7))) result = -1;
  }
  http.end();
  if (result == 401) {
    accessDenied = true;
    assignment = {};
    challenge = {};
    job = {};
    pending = {};
    mode = Mode::Idle;
    tell("Clave invalidada");
  }
  if (result == 429 || result >= 500 || result <= 0) apiPause = millis() + 3000;
  serverReachable = result >= 200 && result < 500 && result != 401;
  return result;
}

void queue(Delivery kind, const char *path, const JsonDocument &body) {
  pending = {};
  pending.kind = kind;
  assignText(pending.path, path);
  serializeJson(body, pending.body, sizeof(pending.body));
  pending.next = millis();
  pending.until = millis() + 90000;
  pending.backoff = 1000;
}

void finishWrite(const char *failure, const char *readback = nullptr) {
  JsonDocument body;
  body["lease_id"] = job.lease;
  char path[96];
  snprintf(path, sizeof(path), "/commands/%s/%s", job.id, failure ? "result" : "confirm-write");
  if (failure) body["failure"] = failure;
  else body["readback"] = readback;
  queue(failure ? Delivery::Failure : Delivery::Confirm, path, body);
  if (failure) {
    tell(strcmp(failure, "incompatible") == 0 ? "Etiqueta incompatible" :
         strcmp(failure, "readback_error") == 0 ? "Error de relectura" :
         strcmp(failure, "timeout") == 0 ? "Tiempo agotado" : "Error de escritura");
    signalFeedback(Feedback::Rejected);
  }
  job = {};
  job.phase = Phase::Sending;
}

void sendPending() {
  if (pending.kind == Delivery::Empty || !due(pending.next)) return;
  if (due(pending.until)) {
    pending = {};
    job = {};
    tell("Sin confirmar");
    return;
  }
  const Delivery kind = pending.kind;
  JsonDocument reply;
  const int code = request(pending.path, pending.body, reply);
  if (code == 401) return;
  if (code == 429 || code >= 500 || code <= 0) {
    pending.next = millis() + pending.backoff;
    pending.backoff = min(pending.backoff * 2, uint32_t(12000));
    tell("Sin confirmar");
    return;
  }
  const char *status = reply["status"] | "";
  if (kind == Delivery::Attendance && (code == 200 || code == 201) &&
      (strcmp(status, "recorded") == 0 || strcmp(status, "already_recorded") == 0)) {
    tell(strcmp(status, "recorded") == 0 ? "Confirmada" : "Ya registrada");
    signalFeedback(Feedback::Attendance);
  } else if (kind == Delivery::Confirm && code == 200 && strcmp(status, "confirmed") == 0) {
    tell("NFC activada");
    signalFeedback(Feedback::Activated);
  } else if (kind != Delivery::Failure) {
    tell(kind == Delivery::Confirm ? "Activacion rechazada" : "Registro rechazado");
    signalFeedback(Feedback::Rejected);
  }
  pending = {};
  if (kind != Delivery::Attendance) job = {};
  nextState = millis();
}

void setChallenge(JsonVariantConst value, uint32_t start) {
  const char *token = value["token"] | "";
  const char *id = value["assignment_id"] | "";
  const JsonVariantConst qr = value["qr"];
  const uint32_t until = deadlineFrom(value["server_time"] | "", value["expires_at"] | "", start, 90);
  if (!validQr(token) || strcmp(id, assignment.id) || due(until) ||
      (qr["version"] | 0) != 1 || (qr["total_pixels"] | 0) != 58 ||
      (qr["symbol_modules"] | 0) != 21 || (qr["module_pixels"] | 0) != 2 ||
      (qr["quiet_zone_modules"] | 0) != 4 || strcmp(qr["mode"] | "", "alphanumeric") ||
      strcmp(qr["error_correction"] | "", "M")) return;
  assignText(challenge.token, token);
  challenge.until = until;
}

void pollServer() {
  const uint32_t started = millis();
  JsonDocument reply;
  if (request("/state", nullptr, reply) != 200) return;
  const char *value = reply["mode"] | "";
  mode = strcmp(value, "write") == 0 ? Mode::Write :
         strcmp(value, "attendance") == 0 ? Mode::Attendance : Mode::Idle;
  if (mode != Mode::Write && job.phase != Phase::Sending) job = {};
  const JsonVariantConst a = reply["assignment"];
  const char *id = a["id"] | "";
  if (mode != Mode::Attendance || !validUuid(id)) {
    challenge = {};
    assignment = {};
    return;
  }
  if (strcmp(id, assignment.id)) {
    challenge = {};
    nextQr = started;
  }
  assignText(assignment.id, id);
  assignment.until = deadlineFrom(reply["server_time"] | "", a["expires_at"] | "", started, 3600);
  assignment.nfc = assignment.qr = false;
  for (const char *method : a["methods"].as<JsonArrayConst>()) {
    if (!method) continue;
    if (strcmp(method, "nfc") == 0) assignment.nfc = true;
    if (strcmp(method, "qr") == 0) assignment.qr = true;
  }
  if (!assignment.qr || due(assignment.until) || a["challenge"].isNull()) challenge = {};
  else setChallenge(a["challenge"], started);
}

void updateQr() {
  const uint32_t start = millis();
  char body[64];
  snprintf(body, sizeof(body), "{\"assignment_id\":\"%s\"}", assignment.id);
  JsonDocument reply;
  const int code = request("/qr-challenges", body, reply);
  if (code == 200) setChallenge(reply.as<JsonVariantConst>(), start);
  else if (code == 403 || code == 404 || code == 409) challenge = {};
}

bool claimJob() {
  const uint32_t start = millis();
  JsonDocument reply;
  if (request("/commands/claim", "{}", reply) != 200) return false;
  const JsonVariantConst cmd = reply["command"];
  const char *id = cmd["id"] | "", *lease = cmd["lease_id"] | "", *token = cmd["credential_token"] | "";
  const uint32_t until = deadlineFrom(cmd["server_time"] | "", cmd["lease_until"] | "", start, 90);
  if (!validUuid(id) || !validUuid(lease) || !TerminalNdef::validCredential(token) || due(until)) {
    job = {};
    return false;
  }
  const bool same = strcmp(id, job.id) == 0 && strcmp(lease, job.lease) == 0 && strcmp(token, job.token) == 0;
  if (!same) { job = {}; job.phase = Phase::Place; }
  assignText(job.id, id);
  assignText(job.lease, lease);
  assignText(job.token, token);
  job.until = until;
  return true;
}

struct Tag { uint8_t uid[10], length; };
constexpr size_t TagWindow = 96;
enum class TagRead : uint8_t { Ok, WrongUid, Unreadable, NoNdef, Protected };

TagRead readType2(const Tag &tag, uint8_t (&bytes)[TagWindow], size_t &length, bool &writable) {
  uint8_t cap[4];
  if (tag.length != 7) return TagRead::WrongUid;
  if (!reader.ntag2xx_ReadPage(3, cap)) return TagRead::Unreadable;
  if (cap[0] != 0xE1 || (cap[1] >> 4) != 1) return TagRead::NoNdef;
  if (cap[3] >> 4) return TagRead::Protected;
  length = min(size_t(cap[2]) * 8, sizeof(bytes));
  writable = cap[3] == 0;
  if (!length) return TagRead::NoNdef;
  for (size_t offset = 0; offset < length; offset += 4) {
    if (!reader.ntag2xx_ReadPage(4 + offset / 4, bytes + offset)) return TagRead::Unreadable;
  }
  return TagRead::Ok;
}

bool writeVerifiedPage(uint8_t page, uint8_t *bytes) {
  uint8_t readback[4];
  return !due(job.until) && reader.ntag2xx_WritePage(page, bytes) &&
         reader.ntag2xx_ReadPage(page, readback) && memcmp(bytes, readback, sizeof(readback)) == 0;
}

bool writeType2(const char *value, const uint8_t *previous, size_t offset) {
  uint8_t encoded[TerminalNdef::EncodedSize];
  if (!TerminalNdef::encode(value, encoded)) return false;
  uint8_t bytes[TerminalNdef::MaxWriteSize]{};
  memcpy(bytes, previous, offset);
  memcpy(bytes + offset, encoded, sizeof(encoded));
  const size_t firstPageOffset = offset & ~size_t(3);
  const uint8_t firstPage = 4 + firstPageOffset / 4;
  uint8_t empty[4]{};
  const size_t prefixInPage = offset - firstPageOffset;
  memcpy(empty, bytes + firstPageOffset, prefixInPage);
  empty[prefixInPage] = 0x03;
  empty[prefixInPage + 2] = 0xFE;
  if (!writeVerifiedPage(firstPage, empty)) return false;
  // Publish the record length after writing the body. Never touch lock/config pages.
  for (size_t cursor = firstPageOffset + 4; cursor < offset + sizeof(encoded); cursor += 4) {
    if (!writeVerifiedPage(4 + cursor / 4, bytes + cursor)) return false;
  }
  return writeVerifiedPage(firstPage, bytes + firstPageOffset);
}

void reportTag(const Tag &tag, TagRead read, bool writable, bool room, bool blank, bool valid) {
  const char *result = "formato no reconocido";
  switch (read) {
    case TagRead::WrongUid: result = "fuera del perfil Type 2 de esta terminal"; break;
    case TagRead::Unreadable: result = "memoria Type 2 no legible"; break;
    case TagRead::NoNdef: result = "sin formato NDEF Type 2 compatible"; break;
    case TagRead::Protected: result = "lectura Type 2 restringida"; break;
    case TagRead::Ok:
      result = !writable ? "Type 2 de solo lectura o protegida" :
               !room ? "Type 2 sin espacio suficiente" :
               blank ? "Type 2 vacia, escritura permitida" :
               valid ? "Type 2 con una credencial SmartAulaUES" : "Type 2 con contenido existente";
      break;
  }
  Serial.printf("Diagnostico NFC | UID de %u bytes | %s\n", unsigned(tag.length), result);
}

void present(const Tag &tag) {
  if (!inspectTag) {
    if (pending.kind != Delivery::Empty || job.phase == Phase::Remove || job.phase == Phase::Sending) return;
    if (job.phase == Phase::Retap && (job.uidLength != tag.length || memcmp(job.uid, tag.uid, tag.length))) {
      tell("Etiqueta distinta");
      signalFeedback(Feedback::Rejected);
      return;
    }
    if (configured && mode != Mode::Write && (mode != Mode::Attendance || !assignment.nfc || due(assignment.until))) return;
    if (configured && mode == Mode::Attendance && (!canRequest() || !serverReachable)) {
      tell("Sin conexion");
      return;
    }
    if (mode == Mode::Write && (job.phase == Phase::Empty || due(job.until) || !canRequest() || !serverReachable)) return;
  }

  uint8_t bytes[TagWindow]{};
  size_t length = 0;
  bool writable = false;
  const TagRead read = readType2(tag, bytes, length, writable);
  const bool compatible = read == TagRead::Ok;
  const size_t offset = TerminalNdef::writeOffset(bytes, length);
  const bool room = length >= ((offset + TerminalNdef::EncodedSize + 3) & ~size_t(3));
  const bool blank = compatible && TerminalNdef::blank(bytes, length);
  Credential value{};
  const bool valid = compatible && TerminalNdef::decode(bytes, length, value);
  if (inspectTag) {
    inspectTag = false;
    reportTag(tag, read, writable, room, blank, valid);
    return;
  }
  if (!configured) {
    tell(compatible ? "NFC tipo 2 detectada" : "NFC: otro tipo");
    return;
  }
  if (job.phase == Phase::Place) {
    if (!compatible || !writable || !room || (!valid && !blank) ||
        (valid && bytes[offset] != 0x03)) {
      reportTag(tag, read, writable, room, blank, valid);
      finishWrite("incompatible");
      return;
    }
    tell("Escribiendo");
    showStatus();
    if (!writeType2(job.token, bytes, offset)) {
      finishWrite("write_error");
      return;
    }
    job.uidLength = tag.length;
    memcpy(job.uid, tag.uid, tag.length);
    job.phase = Phase::Remove;
    tell("Retira etiqueta");
    signalFeedback(Feedback::Written);
    return;
  }
  if (job.phase == Phase::Retap) {
    if (!valid || strcmp(value, job.token)) finishWrite("readback_error");
    else finishWrite(nullptr, value);
    return;
  }
  if (!valid) {
    tell("NFC sin credencial");
    signalFeedback(Feedback::Rejected);
    return;
  }
  if (due(assignment.until)) return;
  char event[37];
  eventUuid(event);
  JsonDocument body;
  body["event_id"] = event;
  body["assignment_id"] = assignment.id;
  body["credential_token"] = value;
  queue(Delivery::Attendance, "/nfc-readings", body);
  tell("Verificando");
}

void pollReader() {
  if (!readerReady) {
    if (!due(nextProbe)) return;
    readerReady = reader.begin() && (reader.getFirmwareVersion() >> 24) == 0x32 &&
                  reader.SAMConfig() && reader.setPassiveActivationRetries(0x01);
    nextProbe = millis() + 2500;
    if (readerReady) Serial.println("PN532 SPI OK");
    return;
  }
  uint8_t command[] = {PN532_COMMAND_INLISTPASSIVETARGET, 1, PN532_MIFARE_ISO14443A};
  if (!reader.sendCommandCheckAck(command, sizeof(command), 175)) {
    if (++spiFailures >= 4) {
      spiFailures = 0;
      readerReady = false;
      nextProbe = millis() + 250;
      Serial.println("PN532 sin respuesta; reintentando");
    }
    return;
  }
  spiFailures = 0;
  Tag tag{};
  if (reader.readDetectedPassiveTargetID(tag.uid, &tag.length)) {
    if (tag.length != 4 && tag.length != 7 && tag.length != 10) return;
    lastCard = millis();
    if (!cardPresent) {
      cardPresent = true;
      present(tag);
      lastCard = millis();
    }
  } else if (cardPresent && millis() - lastCard >= CardGap) {
    cardPresent = false;
    if (job.phase == Phase::Remove) job.phase = Phase::Retap;
  }
}

bool validSettings(const Settings &value) {
  if (!memchr(value.ssid, '\0', sizeof(value.ssid)) || !memchr(value.password, '\0', sizeof(value.password)) ||
      !memchr(value.secret, '\0', sizeof(value.secret))) return false;
  const size_t length = strlen(value.password);
  return value.ssid[0] && (length == 0 || length >= 8) && validSecret(value.secret);
}

void handleLine(const char *line) {
  if (strcmp(line, "DIAG-NFC") == 0) {
    if (!readerReady) Serial.println("Diagnostico NFC | PN532 sin respuesta");
    else if (mode == Mode::Write || pending.kind != Delivery::Empty || (mode == Mode::Attendance && assignment.nfc)) {
      Serial.println("Diagnostico NFC | terminal ocupada con NFC");
    } else {
      inspectTag = true;
      inspectUntil = millis() + 15000;
      cardPresent = false;
      Serial.println("Acerca una tarjeta para diagnosticar");
    }
    return;
  }
  if (strcmp(line, "STATUS") == 0) {
    Serial.printf("Estado | %s | OLED %s | PN532 %s | configurada %s | Wi-Fi %s | HTTPS %s\n", Version,
        oledAddress ? "OK" : "sin respuesta", readerReady ? "OK" : "sin respuesta", configured ? "si" : "no",
        WiFi.status() == WL_CONNECTED ? "conectado" : "desconectado",
        accessDenied ? "clave invalidada" : serverReachable ? "OK" : "sin confirmar");
    return;
  }
  if (strcmp(line, "TEST") == 0 && !configured) {
    assignText(challenge.token, "ABCDEFGHIJKLMNOPQRST");
    challenge.until = millis() + 20000;
    signalFeedback(Feedback::Attendance);
    Serial.println("Prueba local de OLED, LED y buzzer");
    return;
  }
  if (strcmp(line, "TEST-NFC") == 0) {
    if (!feedbackQueue) Serial.println("Avisos NFC no disponibles");
    else if (job.phase != Phase::Empty || pending.kind != Delivery::Empty || (mode == Mode::Attendance && assignment.nfc)) {
      Serial.println("Termina el registro NFC antes de la prueba");
    } else {
      signalFeedback(Feedback::Test);
    }
    return;
  }
  if (strncmp(line, "PROVISION ", 10)) return;
  JsonDocument doc;
  if (deserializeJson(doc, line + 10, DeserializationOption::NestingLimit(2))) {
    Serial.println("Configuracion privada invalida");
    return;
  }
  const char *ssid = doc["ssid"] | "", *password = doc["password"] | "", *secret = doc["secret"] | "";
  Settings value{};
  if (strlen(ssid) >= sizeof(value.ssid) || strlen(password) >= sizeof(value.password) ||
      !validSecret(secret)) { Serial.println("Configuracion privada invalida"); return; }
  assignText(value.ssid, ssid);
  assignText(value.password, password);
  assignText(value.secret, secret);
  if (!validSettings(value) || preferences.putBytes("config", &value, sizeof(value)) != sizeof(value)) {
    Serial.println("No se pudo guardar la configuracion privada");
    return;
  }
  Serial.println("Configuracion guardada. Reiniciando.");
  Serial.flush();
  ESP.restart();
}

void serialInput() {
  static char line[768];
  static size_t length = 0;
  static bool overflow = false;
  while (Serial.available()) {
    const char c = Serial.read();
    if (c == '\r') continue;
    if (c == '\n') {
      if (!overflow) { line[length] = '\0'; handleLine(line); }
      memset(line, 0, sizeof(line));
      length = 0;
      overflow = false;
    } else if (c == '\0' || length + 1 >= sizeof(line)) overflow = true;
    else if (!overflow) line[length++] = c;
  }
}

void setup() {
  pinMode(Led, OUTPUT);
  pinMode(Buzzer, OUTPUT);
  digitalWrite(Led, LOW);
  digitalWrite(Buzzer, LOW);
  Serial.begin(115200);
  Serial.println("SmartAulaUES terminal. STATUS | TEST | TEST-NFC | DIAG-NFC | PROVISION privada");
  feedbackQueue = xQueueCreate(1, sizeof(Feedback));
  if (feedbackQueue && xTaskCreate(feedbackTask, "nfc-avisos", 2048, nullptr, 1, nullptr) != pdPASS) {
    vQueueDelete(feedbackQueue);
    feedbackQueue = nullptr;
  }

  Wire.begin(Sda, Scl, 100000);
  Wire.setTimeOut(30);
  for (uint8_t address : {0x3C, 0x3D}) {
    Wire.beginTransmission(address);
    if (Wire.endTransmission() == 0) { oledAddress = address; break; }
  }
  if (oledAddress) {
    oled.setI2CAddress(oledAddress << 1);
    oled.begin();
    displayQueue = xQueueCreate(1, sizeof(Frame));
    if (displayQueue && xTaskCreate(displayTask, "oled", 4096, nullptr, 1, nullptr) != pdPASS) {
      vQueueDelete(displayQueue);
      displayQueue = nullptr;
    }
  }

  SPI.begin(Sck, Miso, Mosi, Ss);
  nextProbe = millis() + 450;
  setenv("TZ", "UTC0", 1);
  tzset();
  if (preferences.begin("sau-term", false) &&
      preferences.getBytesLength("config") == sizeof(settings) &&
      preferences.getBytes("config", &settings, sizeof(settings)) == sizeof(settings)) {
    configured = validSettings(settings);
  }
  if (configured) {
    WiFi.persistent(false);
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    WiFi.begin(settings.ssid, settings.password);
  }
}

void loop() {
  serialInput();
  if (inspectTag && due(inspectUntil)) {
    inspectTag = false;
    Serial.println("Diagnostico NFC | sin tarjeta");
  }
  if (configured && WiFi.status() == WL_CONNECTED && !ntpStarted) {
    configTime(0, 0, "time.cloudflare.com", "pool.ntp.org");
    ntpStarted = true;
  } else if (WiFi.status() != WL_CONNECTED) serverReachable = false;

  if (assignment.id[0] && due(assignment.until)) { assignment = {}; challenge = {}; }
  if (challenge.token[0] && due(challenge.until)) challenge = {};
  if (job.phase != Phase::Empty && job.phase != Phase::Sending && due(job.until)) finishWrite("timeout");
  if (pending.kind != Delivery::Empty && due(pending.until)) { pending = {}; job = {}; tell("Sin confirmar"); }
  showStatus();

  if (canRequest()) {
    if (due(nextHeartbeat)) {
      nextHeartbeat = millis() + 30000;
      JsonDocument reply;
      char body[60];
      snprintf(body, sizeof(body), "{\"firmware\":\"%s\"}", Version);
      const int code = request("/heartbeat", body, reply);
      if (code != 200) nextHeartbeat = millis() + 6000;
      else Serial.println("Heartbeat HTTPS OK");
    } else if (pending.kind != Delivery::Empty && due(pending.next)) sendPending();
    else if (due(nextState)) { nextState = millis() + 3000; pollServer(); }
    else if (mode == Mode::Write && pending.kind == Delivery::Empty && due(nextClaim)) {
      nextClaim = millis() + 2500;
      claimJob();
    } else if (mode == Mode::Attendance && assignment.qr && !due(assignment.until) && due(nextQr)) {
      nextQr = millis() + 10000;
      updateQr();
    }
  }
  pollReader();
  delay(25);
}
