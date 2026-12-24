# Member directory (`App\Services\MemberDirectory`)

A private list of members, searched by name, where each member decides what the others see (issue #97).

| Class | Does |
|---|---|
| `DirectoryPolicy` | The settings, who is eligible, who may look, and a member's choices |
| `MemberDirectory` | The entries, for the page, the API and the printed copy. The only place that reads contact details |
| `Household` | The spouse and children an entry may name |

Screens: `Member\DirectoryController` (`/member/directory` and `/api/member/directory`) and `MemberDirectoryController`
(`/admin/member-directory`, Members permission). Choices are edited on My Information, or by the office on the member's page.

## Rules

- Off until the office turns it on. Until the office changes them, the defaults show a name and nothing else.
- `members.directory_choices` is null until the member (or the office for them) saves. Null follows the defaults, even when
  they change later. Saving stores every field, so later changes to the defaults don't touch that member.
- Entries: member type "member", not deceased, not known to be under 18, and listed. Contacts are not members, so they are out too.
- Viewers: a login linked to a member of type "member" who is not deceased. Staff without one use the printed copy.
- A hidden field is sent as blank, the same as an empty one. Search looks at first and last names only, since matching on
  a hidden field would reveal it.
- Household names a spouse only if both show their household and both are listed. Children under 18 are named by their
  parent's choice. Grown children are left out. A child with no date of birth is treated as an adult who must agree.
- The printed copy follows the same choices. It is a page to print or save as PDF from the browser, because the PDF library
  can't lay out Hebrew.
