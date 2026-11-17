# State machines in MenuNest

Things that can only be in one of a few conditions have those conditions written down in one place.

## Content search in the plus form (`assets/js/lookup-state.js`)

```
idle --search--> loading --resolve--> results | empty
                    |  \--reject---> error
any --search--> loading   (a new search replaces the old one)
any --clear---> idle      (query too short, or form closed)
```

- Every search gets a number. Only the newest one counts: an answer for an older search is dropped
  as stale, and that check runs before the move check.
- `clear` also bumps the number, so closing the form drops an answer that is still on its way.
- The form shows the state as `data-menunest-lookup="idle|loading|results|empty|error"`, plus
  `data-menunest-mode="search|link"` for the tab and `data-menunest-adding` while an item is being added.
- Tests: `node --test tests/js/*.test.js` (no install needed).

## Still hidden (fine for now)

- The plus form's mode (`search` or `link`) and "adding" flag live in `openAddChild()` in `editor.js`.
  They are simple on/off values shown as data attributes, so they have not been moved into a machine.
- The backup notice (not asked / accepted / "Not now") is two user meta flags read in `MenuNest_Editor`.

## Adding a state

Add it to `STATES` and `MOVES` in `lookup-state.js`, handle it in `transition()`, give it a case in
`renderLookup()` in `editor.js`, and add tests for every move into and out of it.
