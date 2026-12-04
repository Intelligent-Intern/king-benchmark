/* Fixed Chirper benchmark schema, tested byte-for-byte against King's IIBIN codec. */
#ifndef CHIRPER_H
#define CHIRPER_H
#include <stdbool.h>
#include <stdint.h>
#include <stdio.h>
#include <string.h>

#define PAGE_SQL                                                                                             \
    "SELECT c.id,c.text,c.author_id,c.created,c.updated,c.username,c.author_created,c.author_updated,"       \
    "(SELECT count(*)::int FROM bench.chirps) FROM bench.joined c ORDER BY c.id DESC LIMIT 50 OFFSET "       \
    "(($1-1)*50)"
#define DETAIL_SQL                                                                                           \
    "SELECT "                                                                                                \
    "c.id,c.text,c.author_id,c.created,c.updated,c.username,c.author_created,c.author_updated,0::int "       \
    "FROM bench.joined c WHERE c.id=$1"

typedef struct {
    unsigned char *data;
    size_t len, cap;
    bool failed;
} BenchBuf;
typedef struct {
    const char *data;
    size_t len;
} Text;
typedef struct {
    unsigned id, author, total;
    Text body, created, updated, username, author_created, author_updated;
} Row;
typedef bool (*ReadRow)(void *, int, Row *);

static void append_bytes(BenchBuf *b, const void *p, size_t n) {
    if (b->failed || n > b->cap - b->len) {
        b->failed = true;
        return;
    }
    memcpy(b->data + b->len, p, n);
    b->len += n;
}
static void varint(BenchBuf *b, size_t n) {
    unsigned char tmp[10];
    size_t i = 0;
    while (n >= 128) {
        tmp[i++] = (n & 127) | 128;
        n >>= 7;
    }
    tmp[i++] = n;
    append_bytes(b, tmp, i);
}
static void number(BenchBuf *b, unsigned tag, unsigned value) {
    varint(b, tag << 3);
    varint(b, value);
}
static void field(BenchBuf *b, unsigned tag, const void *data, size_t len) {
    varint(b, (tag << 3) | 2);
    varint(b, len);
    append_bytes(b, data, len);
}
static void string_field(BenchBuf *b, unsigned tag, Text t) { field(b, tag, t.data, t.len); }
static void nested(BenchBuf *b, unsigned tag, const BenchBuf *child) {
    if (child->failed)
        b->failed = true;
    else
        field(b, tag, child->data, child->len);
}
static void chirp(BenchBuf *b, const Row *r) {
    unsigned char storage[1024];
    BenchBuf a = {storage, 0, sizeof storage, false};
    number(&a, 1, r->author);
    string_field(&a, 2, r->username);
    string_field(&a, 3, r->author_created);
    string_field(&a, 4, r->author_updated);
    number(b, 1, r->id);
    string_field(b, 2, r->body);
    number(b, 3, r->author);
    string_field(b, 4, r->created);
    string_field(b, 5, r->updated);
    nested(b, 6, &a);
}
#define BASE_URL "http://127.0.0.1:41834/api/v1/chirps"
static void page_url(BenchBuf *b, unsigned tag, unsigned page) {
    char url[96];
    if (page) {
        int n = snprintf(url, sizeof url, BASE_URL "?page=%u", page);
        field(b, tag, url, (size_t)n);
    }
}
static void page_link(BenchBuf *b, unsigned destination, const char *label, bool active) {
    unsigned char storage[256];
    BenchBuf link = {storage, 0, sizeof storage, false};
    page_url(&link, 1, destination);
    field(&link, 2, label, strlen(label));
    if (destination)
        number(&link, 3, destination);
    number(&link, 4, active);
    nested(b, 7, &link);
}
static bool encode_result(BenchBuf *b, bool list, unsigned key, int count, void *ctx, ReadRow read_row) {
    if (count < 1 || count > 50 || (!list && count != 1))
        return false;
    unsigned total = 0;
    if (list)
        number(b, 1, key);
    for (int i = 0; i < count; ++i) {
        Row row;
        if (!read_row(ctx, i, &row))
            return false;
        if (!list) {
            chirp(b, &row);
            return !b->failed;
        }
        unsigned char storage[2048];
        BenchBuf item = {storage, 0, sizeof storage, false};
        chirp(&item, &row);
        nested(b, 2, &item);
        total = row.total;
    }
    unsigned last = (total + 49) / 50;
    unsigned prev = key > 1 ? key - 1 : 0, next = key < last ? key + 1 : 0;
    page_url(b, 3, 1);
    number(b, 4, (key - 1) * 50 + 1);
    number(b, 5, last);
    page_url(b, 6, last);
    page_link(b, prev, "&laquo; Previous", false);
    for (unsigned p = 1; p <= last && !b->failed; ++p) {
        char label[16];
        snprintf(label, sizeof label, "%u", p);
        page_link(b, p, label, p == key);
    }
    page_link(b, next, "Next &raquo;", false);
    page_url(b, 8, next);
    field(b, 9, BASE_URL, sizeof BASE_URL - 1);
    number(b, 10, 50);
    page_url(b, 11, prev);
    number(b, 12, (key - 1) * 50 + count);
    number(b, 13, total);
    return !b->failed;
}
#endif
