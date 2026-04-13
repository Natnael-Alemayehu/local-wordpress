# Radial Reserve - Tire Inventory API

A secure read-only Wordpress REST API that exposes tire inventory data
to partner wholesellers via SKU or tire dimention queries.

---

## Installation
1. Copy the `radial-reverse` folder to:
```
/wp-content/plugins/radial-reserve/
```
2. Go to **Plugins -> Installed Plugins** and activate **Radial Reserve**
3. The plugin automatically imports all 10 tires from `tire-inventory.csv`
    on activation. Find then under **Tire Inventory** in the admin sidebar.
4. Go to **Settings -> Permalinks** and click **Save Changes** to flush routes.

---

## Authentication

Every request must include this header:

|Header | Value |
|---|---|
|`X-Radial-Auth` | `radial-partner-key-2024` |

Missing or incorrect key returns `401 Unauthorized`.

---

## Endpoints 

### Base URL
```
GET /wp-json/radial-reserve/v1/inventory
```

---

### Query by SKU
Returns a single tire object for the exact SKU provided.
```
GET /wp-json/radial-reserve/v1/inventory?sku=TR-MPS-001
```

**Response (200 OK)**
```json

```

**Response - SKU not found (404):**
```json

```

### Query by Size
Returns an array of all tires matching the given dimentsion string.

```
GET /wp-json/radial-reserve/v1/inventory?size=245/44R18
```
**Response (200 OK).**
```json

```

### Missing parameters (400)
```
GET /wp-json/radial-reserve/v1/inventory
```

```json

```

---

## Availability Status Logic
| Stock Count | Status | Delivery Estimate |
|---|---|---|
| >5 | In Stock| 1-day delivery|
| 1-5 | Low Stock | 2-day delivery|
| 0 | Backordered | 7-day delivery|


---

### cURL Test Commands
```bash
#SKU lookup - valid key
curl -L "http://tire-inventory.local/wp-json/radial-reserve/v1/inventory?sku=TR-MPS-001"\
    -H "X-Radial-Auth: radial-partner-key-2024"\
    -s | python3 -m json.tool

# Size lookup - Valid key
curl -L "http://tire-inventory.local/wp-json/radial-reserve/v1/inventory?size=245/40R18"\
    -H "X-Radial-Auth: radial-partner-key-2024"\
    -s | python3 -m json.tool

# Unauthorized - Wrong key
curl -L "http://tire-inventory.local/wp-json/radial-reserve/v1/inventory?size=245/40R18"\
    -H "X-Radial-Auth: wrong-key"\
    -s | python3 -m json.tool

# Wrong Parameter - no sku or size
curl -L "http://tire-inventory.local/wp-json/radial-reserve/v1/inventory?size=245/40R18"\
    -H "X-Radial-Auth: radial-partner-key-2024"\
    -s | python3 -m json.tool
```

---

## File Structure

```
radial_reserve
├── radial-reserve.php
├── README.md
└── tire-inventory.csv
```