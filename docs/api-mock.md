# API mock

The frontend starts before the backend has an endpoint. `docs/openapi.yaml` holds the accepted
contract, so it can be served as a mock and every page can be built against real response shapes
from day one.

Nothing is installed for this. `npx` fetches the tool, so `package.json`, the lockfile, and the
`npm ci` step in CI stay untouched.

## Start the mock

```bash
npx --yes @stoplight/prism-cli@5 mock docs/openapi.yaml --port 4010
```

## Call it

- Base URL `http://localhost:4010`. Paths are used exactly as written in the contract, without the
  `/api/v1` prefix: `/auth/login`, `/courses`, `/krs`.
- An endpoint that requires a token answers `401` until an `Authorization` header is sent. Any
  value is accepted, because the mock does not verify tokens:

  ```bash
  curl -H "Authorization: Bearer test" http://localhost:4010/courses
  ```

- Sign-in accepts any username and password and returns the success envelope:

  ```bash
  curl -X POST -H 'Content-Type: application/json' \
    -d '{"username":"1152000050","password":"rahasia"}' \
    http://localhost:4010/auth/login
  ```

## What the mock is good for, and what it is not

Responses are generated from the schema, so values are placeholders — `"string"`, `0`, an empty
array. That is enough to build layout, forms, pagination, empty states, and error states. It is
not enough to check a computed number: credit limits, IPS/IPK, and bill totals must be tested
against the real application.

Useful cases the mock covers without a database:

| Case | How |
|---|---|
| Success with data | any `GET` with a bearer token |
| Unauthorized | any protected `GET` without the header |
| Validation error | send a payload that breaks the schema, e.g. a wrong field name |
| Not found | request a detail path with an unknown id |

## Keeping it honest

The mock is only as correct as the contract. When an endpoint changes, `docs/openapi.yaml` changes
in the same pull request, and the mock is restarted to pick it up. If the mock and the real
application disagree, the contract is the one to fix first — otherwise the frontend builds against
a shape the backend will never return.
