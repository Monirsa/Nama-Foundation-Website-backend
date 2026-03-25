# Fix: "The selected status is invalid" Error

## 🔴 **Error Message**

```
HTTP 422: {"success":false,"message":"Validation failed","errors":{"status":["The selected status is invalid."]}}
```

## ✅ **Solution**

The `status` field must be **exactly** one of these values (lowercase, case-sensitive):

- ✅ `"draft"`
- ✅ `"published"`
- ✅ `"cancelled"`

## 🔧 **Quick Fix**

### **Option 1: Use Valid Status Value**

```javascript
// ✅ CORRECT
const eventData = {
    title: "My Event",
    description: "Event description",
    start_date: "2024-12-15 18:00:00",
    status: "draft" // Must be lowercase!
};

await ApiService.createEvent(eventData);
```

### **Option 2: Omit Status (Defaults to "draft")**

```javascript
// ✅ CORRECT - Status will default to "draft"
const eventData = {
    title: "My Event",
    description: "Event description",
    start_date: "2024-12-15 18:00:00",
    // status is optional - will default to "draft"
};

await ApiService.createEvent(eventData);
```

### **Option 3: Convert Status to Lowercase**

If you're getting status from a form, dropdown, or API response, convert it to lowercase:

```javascript
// ✅ CORRECT: Convert to lowercase
const statusFromForm = "Draft"; // or "Published", etc.

const eventData = {
    title: "My Event",
    description: "Event description",
    start_date: "2024-12-15 18:00:00",
    status: statusFromForm.toLowerCase() // "Draft" → "draft"
};

await ApiService.createEvent(eventData);
```

### **Option 4: Validate Before Sending**

```javascript
// ✅ CORRECT: Validate status before sending
const validStatuses = ["draft", "published", "cancelled"];
const userStatus = "Draft"; // From form/input

if (!validStatuses.includes(userStatus.toLowerCase())) {
    alert("Invalid status. Must be: draft, published, or cancelled");
    return;
}

const eventData = {
    title: "My Event",
    description: "Event description",
    start_date: "2024-12-15 18:00:00",
    status: userStatus.toLowerCase()
};

await ApiService.createEvent(eventData);
```

## ❌ **Common Mistakes**

```javascript
// ❌ WRONG - These will cause validation errors
const eventData = {
    status: "Draft",        // Wrong: capitalized
    status: "Published",    // Wrong: capitalized
    status: "Cancelled",    // Wrong: capitalized
    status: "active",       // Wrong: not in allowed list
    status: "inactive",     // Wrong: not in allowed list
    status: "pending",      // Wrong: not in allowed list
    status: "",             // Wrong: empty string
    status: null,           // Wrong: null value
};
```

## 📋 **React/Form Example**

```jsx
const CreateEventForm = () => {
    const [status, setStatus] = useState("draft"); // Default to valid value
    
    const handleSubmit = async (e) => {
        e.preventDefault();
        
        // Ensure status is lowercase
        const eventData = {
            title: formData.title,
            description: formData.description,
            start_date: formData.start_date,
            status: status.toLowerCase() // Convert to lowercase
        };
        
        try {
            const result = await ApiService.createEvent(eventData);
            if (result.success) {
                alert("Event created!");
            }
        } catch (error) {
            console.error("Error:", error);
        }
    };
    
    return (
        <form onSubmit={handleSubmit}>
            <select 
                value={status} 
                onChange={(e) => setStatus(e.target.value)}
            >
                <option value="draft">Draft</option>
                <option value="published">Published</option>
                <option value="cancelled">Cancelled</option>
            </select>
            {/* ... other fields ... */}
        </form>
    );
};
```

## 🧪 **Test with cURL**

```bash
# ✅ CORRECT - Valid status
curl -X POST http://127.0.0.1:8000/api/v1/admin/events \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Test Event",
    "description": "Test description",
    "start_date": "2024-12-15 18:00:00",
    "status": "draft"
  }'

# ❌ WRONG - Invalid status (will return 422)
curl -X POST http://127.0.0.1:8000/api/v1/admin/events \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Test Event",
    "description": "Test description",
    "start_date": "2024-12-15 18:00:00",
    "status": "Draft"
  }'
```

## 📝 **Summary**

- **Valid values:** `"draft"`, `"published"`, `"cancelled"` (lowercase only)
- **Status is optional:** If omitted, defaults to `"draft"`
- **Case-sensitive:** `"Draft"` ≠ `"draft"`
- **Always convert to lowercase** if getting status from user input


