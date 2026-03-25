# FormData Structure Validation for Event Update

## ✅ **Your FormData Structure is CORRECT**

```javascript
FormData {
  title: "Event Title",                    // ✅ Required if present
  description: "<p>Event description HTML</p>", // ✅ Required if present
  short_description: "Brief description",   // ✅ Optional
  start_date: "2024-12-25 14:30:00",      // ✅ Required if present
  end_date: "2024-12-25 18:00:00",        // ✅ Optional
  location: "Event Location",              // ✅ Optional
  status: "draft",                         // ✅ Valid: "draft", "published", or "cancelled"
  featured_image: File,                    // ✅ Optional (only if new image)
  _method: "PUT"                          // ✅ Required for Laravel PUT via POST
}
```

## ✅ **Backend Validation Rules**

The backend accepts exactly what you're sending:

| Field | Validation Rule | Your Value | Status |
|-------|----------------|------------|--------|
| `title` | `sometimes\|required\|string\|max:255` | ✅ "Event Title" | ✅ Valid |
| `description` | `sometimes\|required\|string` | ✅ HTML string | ✅ Valid |
| `short_description` | `nullable\|string\|max:500` | ✅ "Brief description" | ✅ Valid |
| `start_date` | `sometimes\|required\|date` | ✅ "2024-12-25 14:30:00" | ✅ Valid |
| `end_date` | `nullable\|date\|after:start_date` | ✅ "2024-12-25 18:00:00" | ✅ Valid |
| `location` | `nullable\|string\|max:255` | ✅ "Event Location" | ✅ Valid |
| `status` | `in:draft,published,cancelled` | ✅ "draft" | ✅ Valid |
| `featured_image` | `nullable\|image\|max:2048` | ✅ File object | ✅ Valid |
| `_method` | N/A (Laravel routing) | ✅ "PUT" | ✅ Valid |

## 📋 **Field Details**

### **Required Fields (if updating)**
- `title` - Must be present if you're updating the event
- `description` - Must be present if you're updating the event
- `start_date` - Must be present if you're updating the event

### **Optional Fields**
- `short_description` - Can be omitted
- `end_date` - Can be omitted (but if present, must be after start_date)
- `location` - Can be omitted
- `status` - Can be omitted (defaults to current status)
- `featured_image` - Only include if uploading a new image

### **Special Fields**
- `_method: "PUT"` - Required when using POST with FormData for PUT requests
- `galleries` - Not in your example, but can be added if needed

## ✅ **Date Format**

Your date format `"2024-12-25 14:30:00"` is **perfect**:
- Format: `YYYY-MM-DD HH:MM:SS`
- Laravel's date validator accepts this format
- Matches database datetime column format

**Alternative formats that also work:**
- `"2024-12-25T14:30:00"` (ISO format)
- `"2024-12-25 14:30:00.000"` (with milliseconds)
- `"2024-12-25"` (date only, time defaults to 00:00:00)

## ✅ **Status Values**

Your status `"draft"` is correct. Valid values:
- ✅ `"draft"` (lowercase)
- ✅ `"published"` (lowercase)
- ✅ `"cancelled"` (lowercase)

**Invalid values:**
- ❌ `"Draft"` (capitalized)
- ❌ `"Published"` (capitalized)
- ❌ `"active"`, `"inactive"`, etc. (not in allowed list)

## ✅ **File Upload**

Your `featured_image: File` is correct:
- Must be a File object (from `<input type="file">`)
- Max size: 2048 KB (2 MB)
- Valid image types: jpg, jpeg, png, gif, webp, etc.
- Only include if uploading a new image

## 🔧 **Complete Example Code**

```javascript
const handleSave = async () => {
  if (!id) return;
  if (!validateForm()) return;

  setUploading(true);
  try {
    const formDataToSend = new FormData();

    // Required fields
    formDataToSend.append("title", formData.title);
    formDataToSend.append("description", formData.description);
    formDataToSend.append("start_date", 
      new Date(formData.start_date)
        .toISOString()
        .slice(0, 19)
        .replace("T", " ")
    );

    // Optional fields
    if (formData.short_description) {
      formDataToSend.append("short_description", formData.short_description);
    }
    if (formData.end_date) {
      formDataToSend.append("end_date", 
        new Date(formData.end_date)
          .toISOString()
          .slice(0, 19)
          .replace("T", " ")
      );
    }
    if (formData.location) {
      formDataToSend.append("location", formData.location);
    }
    
    // Status (optional, but recommended)
    const statusValue = (formData.status || "draft").toLowerCase();
    formDataToSend.append("status", statusValue);

    // Featured image (only if new image selected)
    if (featuredImage) {
      formDataToSend.append("featured_image", featuredImage);
    }

    // Required for Laravel PUT via POST
    formDataToSend.append("_method", "PUT");

    // Make the request
    const response = await apiClient.postFormData(
      `/admin/events/${id}`,
      formDataToSend
    );

    // Handle response
    const updatedEvent = response?.data?.data || response?.data || response;
    
    sonnerToast.success("Event updated", {
      description: "Your changes have been saved.",
    });

    router.push("/admin/events");
  } catch (err) {
    sonnerToast.error("Error", {
      description: `Failed to update event: ${err.message}`,
    });
  } finally {
    setUploading(false);
  }
};
```

## ⚠️ **Important Notes**

### **1. Partial Updates**
The backend uses `sometimes|required`, which means:
- If you include `title`, it must have a value
- If you include `description`, it must have a value
- If you include `start_date`, it must have a value
- You can omit fields you don't want to update

### **2. Featured Image Behavior**
- If you include `featured_image`: Old image is deleted, new one is uploaded
- If you omit `featured_image`: Old image is kept unchanged

### **3. Galleries (Not in Your Example)**
If you want to update galleries:
```javascript
// ⚠️ WARNING: This will REPLACE all existing galleries
if (galleryImages.length > 0) {
  galleryImages.forEach((file, index) => {
    formDataToSend.append(`galleries[${index}][image]`, file);
  });
}
```

**Better approach**: Upload new galleries separately after update to preserve existing ones.

## ✅ **Summary**

Your FormData structure is **100% correct** and will work perfectly with the backend API! 

The only thing to remember:
- ✅ All fields are correctly formatted
- ✅ Date format is correct
- ✅ Status is lowercase and valid
- ✅ File upload format is correct
- ✅ `_method: "PUT"` is correct for Laravel

You're good to go! 🎉


