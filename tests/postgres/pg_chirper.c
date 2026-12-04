#include "postgres.h"

#include "catalog/pg_type_d.h"
#include "chirper.h"
#include "executor/spi.h"
#include "fmgr.h"

PG_MODULE_MAGIC;
PG_FUNCTION_INFO_V1(bench_iibin);

static bool tuple_row(void *ctx, int i, Row *r) {
    SPITupleTable *table = ctx;
    Datum values[9];
    for (int col = 0; col < 9; ++col) {
        bool missing;
        values[col] = SPI_getbinval(table->vals[i], table->tupdesc, col + 1, &missing);
        if (missing)
            return false;
    }
    r->id = DatumGetInt32(values[0]);
    r->author = DatumGetInt32(values[2]);
    r->total = DatumGetInt32(values[8]);
    Text *fields[] = {&r->body,     &r->created,        &r->updated,
                      &r->username, &r->author_created, &r->author_updated};
    const int cols[] = {1, 3, 4, 5, 6, 7};
    for (int j = 0; j < 6; ++j) {
        text *t = DatumGetTextPP(values[cols[j]]);
        *fields[j] = (Text){VARDATA_ANY(t), VARSIZE_ANY_EXHDR(t)};
    }
    return true;
}

Datum bench_iibin(PG_FUNCTION_ARGS) {
    bool list = PG_GETARG_BOOL(0);
    int key = PG_GETARG_INT32(1);
    if (key < 1 || key > 200)
        ereport(ERROR, (errmsg("invalid benchmark key")));
    static SPIPlanPtr plans[2];
    if (SPI_connect() != SPI_OK_CONNECT)
        elog(ERROR, "SPI connection failed");
    if (!plans[list]) {
        Oid type = INT4OID;
        SPIPlanPtr p = SPI_prepare(list ? PAGE_SQL : DETAIL_SQL, 1, &type);
        if (!p || SPI_keepplan(p) != 0)
            elog(ERROR, "benchmark query prepare failed");
        plans[list] = p;
    }
    Datum arg = Int32GetDatum(key);
    if (SPI_execute_plan(plans[list], &arg, NULL, true, 0) != SPI_OK_SELECT)
        elog(ERROR, "benchmark query failed");
    unsigned char storage[32768];
    BenchBuf buf = {storage, 0, sizeof storage, false};
    if (!encode_result(&buf, list, key, (int)SPI_processed, SPI_tuptable, tuple_row))
        elog(ERROR, "unsupported benchmark result");
    SPI_finish();
    bytea *out = palloc(VARHDRSZ + buf.len);
    SET_VARSIZE(out, VARHDRSZ + buf.len);
    memcpy(VARDATA(out), storage, buf.len);
    PG_RETURN_BYTEA_P(out);
}
