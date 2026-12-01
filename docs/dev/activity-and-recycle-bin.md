# Activity log and recycle bin (for module developers)

## Log changes of a model

Add the `RecordsActivity` trait. Create, change, archive, restore and delete are then logged.

| You may override | Why |
|---|---|
| `activityLabel()` | Name shown in the log (default: `name`) |
| `activityAction($event)` | Rename an event (for example `invitation.cancelled`) |
| `activityIgnored()` | Fields never logged |
| `activityMasksExtra($key)` | Fields logged as "changed" only |

Secrets (passwords, tokens, PINs, hidden fields) are never logged. Email and phone are logged as "changed" only.

For events that are not a model change, call `app(ActivityLog::class)->record('thing.done', $subject, $changes)`.
Add the sentence to `resources/js/i18n/locales/*.json` under `activity.actions`.

## Put a model in the recycle bin

1. Use the `Recyclable` trait (soft delete + who deleted) and implement `RecyclableModel`.
2. Add `deleted_by` and an index on `(school_id, deleted_at)` to the table.
3. Register it in your module's service provider:

```php
app(RecycleBin::class)->register(new RecycleType(
    key: 'student', model: Student::class, label: 'recycle.types.student',
    managePermission: 'students.manage', viewPermission: 'students.view',
));
```

Use `protected: true` for records that must be kept forever (money, published marks).
They are never purged and never deleted forever.
