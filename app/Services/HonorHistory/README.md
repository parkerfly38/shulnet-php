# Honor history (`App\Services\HonorHistory`)

Who has had kibbudim and who has gone without, so gabbaim can share them out fairly (issue #98).

| Class | Does |
|---|---|
| `HonorHistory` | `received()`: honors by member between two dates. `waiting()`: members not honored in so many months |
| `HonorTypes` | Treats "3", "Aliyah 3" and "Shlishi" as one kind of honor, for the filter, counts and names |

Screen and Excel files: `Admin\HonorHistoryController` (`/admin/gabbai/history`, Gabbai permission) and
`App\Exports\HonorHistoryExport`.

## Rules

- An honor counts once its date arrives, by the `site_timezone` setting. The records say who was assigned, not who came.
- The honor filter applies to everything on the page, including the last honor's date. "All aliyot" includes Maftir.
- "Not honored" lists members of type "member" who are not deceased and not known to be under 13. Never honored come
  first. Someone last honored exactly that many months ago is listed. A coming honor is shown beside the name.
- The report by member includes anyone with an honor, whatever their member type.
