#pragma once

#include <stddef.h>
#include <stdint.h>
#include <string.h>

namespace TerminalNdef {
inline constexpr size_t CredentialLength = 51;
inline constexpr size_t EncodedSize = 64;
// NXP NTAG213 data pages at delivery, without the empty NDEF TLV.
inline constexpr uint8_t FactoryLockControl[] = {0x01, 0x03, 0xA0, 0x0C, 0x34};
inline constexpr size_t MaxWriteSize = (EncodedSize + sizeof(FactoryLockControl) + 3) & ~size_t(3);

inline size_t writeOffset(const uint8_t *bytes, size_t size) {
  return size >= sizeof(FactoryLockControl) && memcmp(bytes, FactoryLockControl, sizeof(FactoryLockControl)) == 0
      ? sizeof(FactoryLockControl) : 0;
}

inline bool validCredential(const char *value) {
  if (strlen(value) != CredentialLength || memcmp(value, "SIAA:C1:", 8) != 0) return false;
  for (const char *p = value + 8; *p; ++p) {
    const char c = *p;
    if (!(c >= 'A' && c <= 'Z') && !(c >= 'a' && c <= 'z') &&
        !(c >= '0' && c <= '9') && c != '_' && c != '-') return false;
  }
  return true;
}

inline bool encode(const char *value, uint8_t (&bytes)[EncodedSize]) {
  if (!validCredential(value)) return false;
  // Type 2 TLV followed by one NFC Forum UTF-8 Text record in Spanish.
  const uint8_t header[] = {0x03, 58, 0xD1, 1, 54, 'T', 2, 'e', 's'};
  memset(bytes, 0, sizeof(bytes));
  memcpy(bytes, header, sizeof(header));
  memcpy(bytes + sizeof(header), value, CredentialLength);
  bytes[sizeof(header) + CredentialLength] = 0xFE;
  return true;
}

inline bool decode(const uint8_t *bytes, size_t size, char (&value)[CredentialLength + 1]) {
  value[0] = '\0';
  for (size_t pos = 0; pos < size;) {
    const uint8_t type = bytes[pos++];
    if (type == 0) continue;
    if (type == 0xFE || pos == size) return false;
    size_t length = bytes[pos++];
    if (length == 0xFF) {
      if (size - pos < 2) return false;
      length = size_t(bytes[pos]) * 256 + bytes[pos + 1];
      pos += 2;
    }
    if (length > size - pos) return false;
    if (type != 0x03) {
      pos += length;
      continue;
    }
    if (length < 5) return false;
    const uint8_t *record = bytes + pos;
    const size_t payloadLength = record[2];
    const size_t languageLength = record[4] & 0x3F;
    if (record[0] != 0xD1 || record[1] != 1 || record[3] != 'T' ||
        (record[4] & 0xC0) || length != payloadLength + 4 ||
        payloadLength != 1 + languageLength + CredentialLength) return false;
    memcpy(value, record + 5 + languageLength, CredentialLength);
    value[CredentialLength] = '\0';
    if (validCredential(value)) return true;
    value[0] = '\0';
    return false;
  }
  return false;
}

inline bool blank(const uint8_t *bytes, size_t size) {
  // Preserve the NTAG213 lock descriptor when accepting its empty factory NDEF.
  size_t pos = writeOffset(bytes, size);
  while (pos < size && bytes[pos] == 0) ++pos;
  if (pos == size || bytes[pos] == 0xFE) return true;
  return size - pos >= 3 && bytes[pos] == 0x03 && bytes[pos + 1] == 0 && bytes[pos + 2] == 0xFE;
}
}
