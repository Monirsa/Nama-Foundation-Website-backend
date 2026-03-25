# Fix: "request_payload is not defined" Error

## 🔴 **The Problem**

There are two common errors when creating events:

1. **"request_payload is not defined"** - A variable is referenced but not defined in your frontend code
2. **"The selected status is invalid" (HTTP 422)** - The status value doesn't match the allowed values

## ⚠️ **IMPORTANT: Valid Status Values**

The `status` field **must be exactly one of these** (lowercase, exact match):
- ✅ `"draft"`
- ✅ `"published"`
- ✅ `"cancelled"`

**Invalid values that will cause errors:**
- ❌ `"Draft"` (capitalized)
- ❌ `"Published"` (capitalized)
- ❌ `"active"`, `"inactive"`, `"pending"` (not in allowed list)
- ❌ `""` (empty string)
- ❌ `null` or `undefined` (if status is required)

**Note:** The `status` field is optional when creating an event. If omitted, it will default to `"draft"` in the database.

## ✅ **The Solution**

Here's how to properly create an event in your frontend:

### **Option 1: Simple Event Creation (No Images)**

```javascript
// ✅ CORRECT: Define the event data
const eventData = {
    title: "Foundation Gala 2024",
    description: "Annual fundraising gala event with dinner and auction",
    short_description: "Join us for our annual gala",
    start_date: "2024-12-15 18:00:00",
    end_date: "2024-12-15 23:00:00",
    location: "Grand Hotel Ballroom",
    // ⚠️ IMPORTANT: Status must be exactly one of these (lowercase):
    // "draft", "published", or "cancelled"
    status: "published" // or "draft" or "cancelled" (lowercase only!)
};

// Call the API
try {
    const result = await ApiService.createEvent(eventData);
    if (result.success) {
        console.log("Event created:", result.data);
        alert("Event created successfully!");
    }
} catch (error) {
    console.error("Failed to create event:", error);
    alert("Failed to create event: " + error.message);
}
```

### **Option 2: Event Creation with File Upload (FormData)**

For events with images, you need to use `FormData` instead of JSON:

```javascript
// ✅ CORRECT: Create FormData for file uploads
const createEventWithImages = async () => {
    // Create FormData object
    const formData = new FormData();
    
    // Add text fields
    formData.append('title', 'Foundation Gala 2024');
    formData.append('description', 'Annual fundraising gala event');
    formData.append('short_description', 'Join us for our annual gala');
    formData.append('start_date', '2024-12-15 18:00:00');
    formData.append('end_date', '2024-12-15 23:00:00');
    formData.append('location', 'Grand Hotel Ballroom');
    formData.append('status', 'published');
    
    // Add featured image (if you have a file input)
    const featuredImageInput = document.getElementById('featured_image');
    if (featuredImageInput && featuredImageInput.files[0]) {
        formData.append('featured_image', featuredImageInput.files[0]);
    }
    
    // Add gallery images (if you have multiple file inputs)
    const galleryInputs = document.querySelectorAll('.gallery-image');
    galleryInputs.forEach((input, index) => {
        if (input.files[0]) {
            formData.append(`galleries[${index}][image]`, input.files[0]);
            const altText = input.getAttribute('data-alt-text') || '';
            formData.append(`galleries[${index}][alt_text]`, altText);
        }
    });
    
    // Make the API call with FormData
    try {
        const token = localStorage.getItem('auth_token');
        const response = await fetch('http://127.0.0.1:8000/api/v1/admin/events', {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${token}`,
                // ⚠️ IMPORTANT: Don't set Content-Type for FormData!
                // The browser will set it automatically with the boundary
            },
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            console.log("Event created:", result.data);
            alert("Event created successfully!");
            return result;
        } else {
            throw new Error(result.message || 'Failed to create event');
        }
    } catch (error) {
        console.error("Failed to create event:", error);
        alert("Failed to create event: " + error.message);
        throw error;
    }
};
```

### **Option 3: React Component Example**

```jsx
import React, { useState } from 'react';
import ApiService from '../services/apiService';

const CreateEventForm = () => {
    const [formData, setFormData] = useState({
        title: '',
        description: '',
        short_description: '',
        start_date: '',
        end_date: '',
        location: '',
        status: 'draft',
    });
    const [featuredImage, setFeaturedImage] = useState(null);
    const [galleryImages, setGalleryImages] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const handleInputChange = (e) => {
        const { name, value } = e.target;
        setFormData(prev => ({
            ...prev,
            [name]: value
        }));
    };

    const handleFeaturedImageChange = (e) => {
        setFeaturedImage(e.target.files[0]);
    };

    const handleGalleryImageChange = (index, e) => {
        const newGalleryImages = [...galleryImages];
        newGalleryImages[index] = {
            file: e.target.files[0],
            alt_text: newGalleryImages[index]?.alt_text || ''
        };
        setGalleryImages(newGalleryImages);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setLoading(true);
        setError(null);

        try {
            // Create FormData for file uploads
            const requestData = new FormData();
            
            // Add text fields
            Object.keys(formData).forEach(key => {
                if (formData[key]) {
                    requestData.append(key, formData[key]);
                }
            });
            
            // Add featured image
            if (featuredImage) {
                requestData.append('featured_image', featuredImage);
            }
            
            // Add gallery images
            galleryImages.forEach((gallery, index) => {
                if (gallery.file) {
                    requestData.append(`galleries[${index}][image]`, gallery.file);
                    if (gallery.alt_text) {
                        requestData.append(`galleries[${index}][alt_text]`, gallery.alt_text);
                    }
                }
            });
            
            // Make API call
            const token = localStorage.getItem('auth_token');
            const response = await fetch('http://127.0.0.1:8000/api/v1/admin/events', {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${token}`,
                },
                body: requestData
            });
            
            const result = await response.json();
            
            if (result.success) {
                alert('Event created successfully!');
                // Reset form or redirect
                window.location.href = '/admin/events';
            } else {
                setError(result.message || 'Failed to create event');
            }
        } catch (err) {
            setError(err.message || 'Failed to create event');
            console.error('Error creating event:', err);
        } finally {
            setLoading(false);
        }
    };

    return (
        <form onSubmit={handleSubmit}>
            {error && <div className="error">{error}</div>}
            
            <input
                type="text"
                name="title"
                value={formData.title}
                onChange={handleInputChange}
                placeholder="Event Title"
                required
            />
            
            <textarea
                name="description"
                value={formData.description}
                onChange={handleInputChange}
                placeholder="Event Description"
                required
            />
            
            <input
                type="datetime-local"
                name="start_date"
                value={formData.start_date}
                onChange={handleInputChange}
                required
            />
            
            <input
                type="file"
                accept="image/*"
                onChange={handleFeaturedImageChange}
            />
            
            <button type="submit" disabled={loading}>
                {loading ? 'Creating...' : 'Create Event'}
            </button>
        </form>
    );
};

export default CreateEventForm;
```

## 🔧 **Updated ApiService for File Uploads**

If you want to update your `ApiService` to handle file uploads:

```javascript
// services/apiService.js
class ApiService {
    static async request(url, options = {}) {
        const token = localStorage.getItem('auth_token');
        
        const defaultOptions = {
            headers: {
                'Accept': 'application/json',
                ...(token && { 'Authorization': `Bearer ${token}` }),
            },
        };
        
        // Don't set Content-Type for FormData - browser will set it automatically
        if (!(options.body instanceof FormData)) {
            defaultOptions.headers['Content-Type'] = 'application/json';
        }
        
        const response = await fetch(url, {
            ...defaultOptions,
            ...options,
            headers: {
                ...defaultOptions.headers,
                ...(options.headers || {}),
            },
        });
        
        return response.json();
    }
    
    // For JSON data (no files)
    static async createEvent(eventData) {
        return this.request('http://127.0.0.1:8000/api/v1/admin/events', {
            method: 'POST',
            body: JSON.stringify(eventData),
        });
    }
    
    // For FormData (with files)
    static async createEventWithFiles(formData) {
        return this.request('http://127.0.0.1:8000/api/v1/admin/events', {
            method: 'POST',
            body: formData, // FormData object
        });
    }
}
```

## 🐛 **Common Mistakes to Avoid**

1. ❌ **Don't use `request_payload`** - Use `eventData`, `formData`, or a descriptive variable name
2. ❌ **Don't set Content-Type for FormData** - Let the browser set it automatically
3. ❌ **Don't use JSON.stringify with files** - Use FormData instead
4. ❌ **Invalid status values** - Status must be exactly: `"draft"`, `"published"`, or `"cancelled"` (lowercase)
   - ❌ Wrong: `"Draft"`, `"Published"`, `"active"`, `"inactive"`, `"pending"`
   - ✅ Correct: `"draft"`, `"published"`, `"cancelled"`
5. ✅ **Always check if files exist** before appending to FormData
6. ✅ **Handle errors properly** with try/catch
7. ✅ **Status is optional** - If you don't provide status, it will default to "draft" in the database

## 📝 **Quick Fix for Your Current Code**

### Fix 1: Undefined Variable Error

If you have code like this:
```javascript
// ❌ WRONG
ApiService.createEvent(request_payload);
```

Change it to:
```javascript
// ✅ CORRECT
const eventData = {
    title: "Your Event Title",
    description: "Your event description",
    start_date: "2024-12-15 18:00:00",
    status: "draft" // Must be lowercase: "draft", "published", or "cancelled"
};
ApiService.createEvent(eventData);
```

### Fix 2: Invalid Status Error

If you're getting "The selected status is invalid", check your status value:

```javascript
// ❌ WRONG - These will fail validation
const eventData = {
    status: "Draft",        // Wrong: capitalized
    status: "Published",    // Wrong: capitalized
    status: "active",       // Wrong: not in allowed list
    status: "pending",      // Wrong: not in allowed list
    status: "",             // Wrong: empty string
};

// ✅ CORRECT - Only these values are accepted
const eventData = {
    status: "draft",       // ✅ Correct
    status: "published",   // ✅ Correct
    status: "cancelled",   // ✅ Correct
    // Or omit status entirely (will default to "draft")
};
```

### Fix 3: Ensure Status is Lowercase

If you're getting status from a form or dropdown, convert it to lowercase:

```javascript
// ✅ CORRECT: Convert to lowercase
const eventData = {
    title: "Your Event",
    description: "Description",
    start_date: "2024-12-15 18:00:00",
    status: statusValue.toLowerCase() // Convert "Draft" → "draft"
};

// Or validate before sending
const validStatuses = ["draft", "published", "cancelled"];
if (!validStatuses.includes(statusValue.toLowerCase())) {
    alert("Invalid status. Must be: draft, published, or cancelled");
    return;
}
```

## 🧪 **Test the API Directly**

You can test the API using curl or Postman:

```bash
curl -X POST http://127.0.0.1:8000/api/v1/admin/events \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Test Event",
    "description": "Test description",
    "start_date": "2024-12-15 18:00:00",
    "status": "draft"
  }'
```

This will help you verify the backend is working correctly before fixing the frontend.

