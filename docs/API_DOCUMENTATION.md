# Public API, version 1

Base address: `https://therapista.co.za/api/v1`

The API is read-only and needs no key. It returns what the public pages show, from the same code, so an unverified or unsubscribed practitioner never appears in one and not the other. Each address may make 60 requests a minute. After that the answer is `429` with a `Retry-After` header.

Dates are formatted for `Africa/Johannesburg` and amounts are formatted in rand.

## `GET /therapists`

| Parameter                                         | Values                                                                             |
| ------------------------------------------------- | ---------------------------------------------------------------------------------- |
| `name`                                            | Words from the practitioner's name                                                 |
| `discipline`, `specialisation`, `language`, `for` | One slug, or several separated by commas. `for` is the client group.               |
| `province`, `city`, `suburb`                      | Slug. Ignored when `mode=online`, because online sessions have no location.        |
| `radius`                                          | `5`, `10`, `25`, `50` or `100` km around the city or suburb                        |
| `mode`                                            | `online`, `in_person` or `both`                                                    |
| `medical_aid`                                     | `1` for anyone who accepts medical aid                                             |
| `scheme`                                          | Scheme slug                                                                        |
| `plan`                                            | Plan number from `/medical-schemes`                                                |
| `registered_with`                                 | Council abbreviation, such as `HPCSA`                                              |
| `gender`                                          | `female`, `male` or `non-binary`                                                   |
| `min_fee`, `max_fee`                              | Whole rand                                                                         |
| `accepting`, `verified`, `bookable`               | `1`                                                                                |
| `available`                                       | `today` or `week`                                                                  |
| `sort`                                            | `relevance`, `nearest`, `fee_low`, `fee_high`, `newest`, `verified` or `available` |
| `page`, `per_page`                                | `per_page` is 1 to 50, normally 12                                                 |

Unknown slugs are ignored, so old links keep working. `meta.filters` shows which filters were applied.

```json
{
    "data": [
        {
            "id": 1,
            "slug": "naledi-mokoena-johannesburg",
            "name": "Naledi Mokoena",
            "title": "Clinical Psychologist",
            "verified": true,
            "discipline": "Clinical Psychologist",
            "specialisations": ["Anxiety / Panic", "CBT"],
            "location": "Rosebank, Johannesburg",
            "online": true,
            "in_person": true,
            "fee_from": "R1,000",
            "medical_aid": {
                "acceptance": "selected",
                "schemes": ["Discovery Health", "GEMS"],
                "more": 0,
                "match": null
            },
            "can_book": true,
            "next_available": "Mon 28 Dec, 09:00",
            "url": "https://therapista.co.za/therapists/naledi-mokoena-johannesburg"
        }
    ],
    "meta": {
        "current_page": 1,
        "last_page": 18,
        "per_page": 1,
        "total": 18,
        "filters": {}
    }
}
```

When you filter by scheme or plan, `medical_aid.match` says how sure the answer is, for example that the practitioner accepts the scheme but has not confirmed that plan. Show it with every result. Being listed is not a guarantee of cover.

## `GET /therapists/{slug}`

The full public profile under `data`. `404` if the practitioner is not listed.

## `GET /locations?q=sand`

Cities and suburbs matching the text, with the slugs to use in a search.

## Lists for building filters

`GET /specialisations`, `/disciplines`, `/languages`, `/client-groups`, `/provinces`, `/medical-schemes`

Each returns `data` as a list of `value` and `label`. Medical schemes also hold their `plans`.

## Errors

| Code  | Meaning                                    |
| ----- | ------------------------------------------ |
| `404` | No such practitioner or list               |
| `422` | A parameter is invalid. `errors` names it. |
| `429` | Too many requests                          |
| `503` | Maintenance                                |

## Payment notifications

`POST /webhooks/payfast` is for PayFast only. It checks the sender's address, the signature and the merchant number, stores the message once, and answers `200`. A queued job then confirms it with PayFast and compares the amount before anything is activated.

## Versions

Fields may be added to version 1. Removing or renaming one needs version 2. A mobile app that lets people sign in or book will need authenticated endpoints, which do not exist yet.
