#include "php.h"

#include "chirper.h"
#include <arpa/inet.h>
#include <libpq-fe.h>

static PGconn *db;
static bool pq_row(void *ctx, int i, Row *r) {
    PGresult *res = ctx;
    for (int col = 0; col < 9; ++col)
        if (PQgetisnull(res, i, col))
            return false;
    const int cols[] = {0, 2, 8};
    unsigned *nums[] = {&r->id, &r->author, &r->total};
    for (int j = 0; j < 3; ++j) {
        uint32_t n;
        if (PQgetlength(res, i, cols[j]) != sizeof n)
            return false;
        memcpy(&n, PQgetvalue(res, i, cols[j]), sizeof n);
        *nums[j] = ntohl(n);
    }
    const int strings[] = {1, 3, 4, 5, 6, 7};
    Text *fields[] = {&r->body,     &r->created,        &r->updated,
                      &r->username, &r->author_created, &r->author_updated};
    for (int j = 0; j < 6; ++j)
        *fields[j] = (Text){PQgetvalue(res, i, strings[j]), PQgetlength(res, i, strings[j])};
    return true;
}
static bool prepare(const char *name, const char *sql) {
    PGresult *res = PQprepare(db, name, sql, 0, NULL);
    bool ok = PQresultStatus(res) == PGRES_COMMAND_OK;
    PQclear(res);
    return ok;
}
PHP_FUNCTION(bench_chirper) {
    bool list, in_db;
    zend_long key;
    ZEND_PARSE_PARAMETERS_START(3, 3)
        Z_PARAM_BOOL(list)
        Z_PARAM_LONG(key)
        Z_PARAM_BOOL(in_db)
    ZEND_PARSE_PARAMETERS_END();
    if (key < 1 || key > 200) {
        zend_value_error("invalid benchmark key");
        RETURN_THROWS();
    }
    if (!db) {
        db = PQconnectdb("");
        if (PQstatus(db) != CONNECTION_OK || !prepare("page", PAGE_SQL) || !prepare("detail", DETAIL_SQL) ||
            !prepare("encoded", "SELECT bench.iibin($1::bool,$2::int)")) {
            zend_throw_error(NULL, "benchmark connection or prepare failed: %s", PQerrorMessage(db));
            PQfinish(db);
            db = NULL;
            RETURN_THROWS();
        }
    }
    char id[16];
    snprintf(id, sizeof id, "%u", (unsigned)key);
    const char *args[] = {list ? "true" : "false", id};
    PGresult *res = PQexecPrepared(db, in_db ? "encoded" : (list ? "page" : "detail"), in_db ? 2 : 1,
                                   in_db ? args : args + 1, NULL, NULL, 1);
    if (PQresultStatus(res) != PGRES_TUPLES_OK) {
        zend_throw_error(NULL, "benchmark query: %s", PQresultErrorMessage(res));
        PQclear(res);
        RETURN_THROWS();
    }
    if (in_db && PQntuples(res) == 1 && !PQgetisnull(res, 0, 0)) {
        RETVAL_STRINGL(PQgetvalue(res, 0, 0), PQgetlength(res, 0, 0));
    } else if (!in_db) {
        unsigned char storage[32768];
        BenchBuf b = {storage, 0, sizeof storage, false};
        if (encode_result(&b, list, key, PQntuples(res), res, pq_row)) {
            RETVAL_STRINGL((char *)storage, b.len);
        } else
            zend_throw_error(NULL, "unsupported benchmark result");
    } else
        zend_throw_error(NULL, "missing encoded response");
    PQclear(res);
}
ZEND_BEGIN_ARG_INFO_EX(bench_args, 0, 0, 3)
ZEND_ARG_TYPE_INFO(0, list, _IS_BOOL, 0)
ZEND_ARG_TYPE_INFO(0, key, IS_LONG, 0)
ZEND_ARG_TYPE_INFO(0, in_db, _IS_BOOL, 0)
ZEND_END_ARG_INFO()
static const zend_function_entry functions[] = {PHP_FE(bench_chirper, bench_args) PHP_FE_END};
PHP_MSHUTDOWN_FUNCTION(bench_chirper) {
    if (db) {
        PQfinish(db);
        db = NULL;
    }
    return SUCCESS;
}
zend_module_entry bench_module_entry = {STANDARD_MODULE_HEADER,
                                        "bench_chirper",
                                        functions,
                                        NULL,
                                        PHP_MSHUTDOWN(bench_chirper),
                                        NULL,
                                        NULL,
                                        NULL,
                                        "0.1",
                                        STANDARD_MODULE_PROPERTIES};
ZEND_GET_MODULE(bench)
