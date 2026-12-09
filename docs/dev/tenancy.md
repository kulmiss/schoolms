# How school separation works (for developers)

| Rule | Where |
|---|---|
| School-owned model = `use BelongsToSchool` + `#[UseEloquentBuilder(SchoolBuilder::class)]` + a factory | `app/Models/Concerns/BelongsToSchool.php` |
| No school selected → reading or writing school data throws `MissingSchoolContext` (fail-closed) | `app/Tenancy/SchoolScope.php` |
| Writing a row for another school, or moving a row, throws `CrossSchoolWrite` | trait + `SchoolBuilder` |
| `forceDelete()`, `insert*()`, `upsert()`, `insertUsing()` are guarded | `app/Tenancy/SchoolBuilder.php` |
| Platform code that must see all schools: `app(CurrentSchool::class)->bypass(fn () => ...)` | rare, review carefully |
| Run as one school: `->runAs($school, function () { ... })` | jobs, commands |
| Queued jobs keep the school they were sent from | `AppServiceProvider` |

Automatic tests (no extra work for a new model):
- `SchoolIsolationTest` runs every check on every school-owned model it finds in `app/` and `modules/`.
- `SchemaGuardTest` fails if a new table has no `school_id` (unless it is a listed platform table).

Gotcha: `Job::dispatch()` sends the job when the returned object is destroyed. Inside `runAs()`, use a block closure
(`function () { Job::dispatch(); }`), not an arrow function, or the job is sent after the school is switched back.
