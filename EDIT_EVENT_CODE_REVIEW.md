# Edit Event Code Review

## ✅ **What's Correct in Your Code**

1. **Gallery format**: Using `galleries[${index}][image]` ✅ - Matches backend expectations
2. **Status handling**: Converting to lowercase ✅ - Correct
3. **Date format**: Using `YYYY-MM-DD HH:MM:SS` ✅ - Should work
4. **PUT method**: Using `_method=PUT` with POST ✅ - Laravel standard
5. **No extra fields**: Not sending `eventType` or `topics` ✅ - Good

## ⚠️ **Important Issue Found**

### **Gallery Replacement Behavior**

**CRITICAL**: When you send `galleries` in the update request, the backend **deletes ALL existing gallery images** and replaces them with only the new ones you're sending.

Looking at the backend code (EventController.php lines 357-377):
```php
// Handle gallery images
if ($request->has('galleries')) {
    // Delete existing gallery images
    foreach ($event->galleries as $gallery) {
        Storage::disk('s3')->delete($gallery->image_path);
        $gallery->delete();
    }
    
    // Upload new gallery images
    foreach ($request->galleries as $index => $gallery) {
        // ... creates new galleries
    }
}
```

**This means:**
- If you have 5 existing gallery images
- And you add 2 new ones in the form
- **Result: Only the 2 new images will remain (5 old ones deleted)**

## 🔧 **Solutions**

### **Option 1: Keep Existing + Add New (Recommended)**

If you want to preserve existing galleries and only add new ones, you have two approaches:

#### **A. Upload New Galleries Separately After Update**

```javascript
const handleSave = async () => {
  if (!id) return;
  if (!validateForm()) return;

  setUploading(true);
  try {
    // 1. Update event WITHOUT galleries
    const formDataToSend = new FormData();
    
    // Add all fields EXCEPT galleries
    formDataToSend.append("title", formData.title);
    formDataToSend.append("description", formData.description);
    // ... other fields ...
    
    // Don't add galleries here!
    
    formDataToSend.append("_method", "PUT");
    const response = await apiClient.postFormData(
      `/admin/events/${id}`,
      formDataToSend
    );

    // 2. Upload new gallery images separately (one by one)
    if (galleryImages.length > 0) {
      for (const file of galleryImages) {
        const galleryFormData = new FormData();
        galleryFormData.append("image", file);
        
        await apiClient.postFormData(
          `/admin/events/${id}/galleries`, // Use the addGallery endpoint
          galleryFormData
        );
      }
    }

    setGalleryImages([]);
    sonnerToast.success("Event updated", {
      description: "Your changes have been saved.",
    });
    
    // Refresh to get updated data
    // ... refresh logic ...
    
  } catch (err) {
    // ... error handling ...
  } finally {
    setUploading(false);
  }
};
```

#### **B. Include Existing Gallery IDs (Requires Backend Change)**

This would require modifying the backend to accept a `keep_galleries` parameter or similar. Not recommended unless you can modify the backend.

### **Option 2: Replace All Galleries (Current Behavior)**

If you're okay with replacing all galleries, your current code is fine, but you should:

1. **Show a warning to users** that existing galleries will be deleted
2. **Include existing gallery images in the form** if you want to keep them

```javascript
// Track existing galleries separately
const [existingGalleries, setExistingGalleries] = useState([]);

// When fetching event, store existing galleries
useEffect(() => {
  // ... fetch event ...
  if (eventData?.galleries) {
    setExistingGalleries(eventData.galleries);
  }
}, [id]);

// When saving, combine existing and new
const handleSave = async () => {
  // ... validation ...
  
  // If you want to keep existing galleries, you'd need to:
  // 1. Convert existing gallery URLs back to files (not possible)
  // 2. Or modify backend to not delete existing ones
  // 3. Or use the separate upload approach (Option 1A)
};
```

## 🐛 **Potential Issues**

### **1. FormData Parsing with PUT**

The backend has custom multipart parsing for PUT requests (lines 281-336), but it only handles text fields. Files should still work via `$request->hasFile()` and `$request->file()`, but nested arrays like `galleries[0][image]` might not be parsed correctly.

**Test this**: Try updating an event with gallery images and see if they're processed correctly.

### **2. Date Format**

Your date format conversion looks correct:
```javascript
const startDate = formData.start_date
  ? new Date(formData.start_date)
      .toISOString()
      .slice(0, 19)
      .replace("T", " ")
  : "";
```

This produces `YYYY-MM-DD HH:MM:SS` which should work, but Laravel's date validation is flexible. If you encounter issues, try:
```javascript
// Alternative: Let Laravel parse ISO format
const startDate = formData.start_date
  ? new Date(formData.start_date).toISOString()
  : "";
```

### **3. Featured Image Update**

Your code correctly handles featured image updates. The backend will:
- Delete old featured image if a new one is provided
- Keep old one if no new one is provided

This is correct! ✅

## ✅ **Recommended Fix**

Here's the **recommended approach** for your edit event page:

```javascript
const handleSave = async () => {
  if (!id) return;
  if (!validateForm()) {
    sonnerToast.error("Validation Error", {
      description: "Please fix the errors in the form",
    });
    return;
  }

  setUploading(true);
  try {
    const formDataToSend = new FormData();

    // Add text fields
    formDataToSend.append("title", formData.title);
    formDataToSend.append("description", formData.description);
    if (formData.short_description)
      formDataToSend.append("short_description", formData.short_description);

    // Format dates
    const startDate = formData.start_date
      ? new Date(formData.start_date).toISOString().slice(0, 19).replace("T", " ")
      : "";
    const endDate = formData.end_date
      ? new Date(formData.end_date).toISOString().slice(0, 19).replace("T", " ")
      : "";

    if (startDate) formDataToSend.append("start_date", startDate);
    if (endDate) formDataToSend.append("end_date", endDate);
    if (formData.location) formDataToSend.append("location", formData.location);

    const statusValue = (formData.status || "draft").toLowerCase();
    formDataToSend.append("status", statusValue);

    // Add featured image if available
    if (featuredImage) {
      formDataToSend.append("featured_image", featuredImage);
    }

    // ⚠️ IMPORTANT: Only add galleries if you want to REPLACE all existing ones
    // If you want to ADD new ones, upload them separately after update
    if (galleryImages.length > 0) {
      // Option A: Replace all galleries (current behavior)
      galleryImages.forEach((file, index) => {
        formDataToSend.append(`galleries[${index}][image]`, file);
      });
      
      // Show warning
      const confirmed = window.confirm(
        "Warning: Adding new gallery images will replace all existing gallery images. Continue?"
      );
      if (!confirmed) {
        setUploading(false);
        return;
      }
    }

    formDataToSend.append("_method", "PUT");

    // Update event
    const response = await apiClient.postFormData(
      `/admin/events/${id}`,
      formDataToSend
    );

    const updatedEvent = response?.data?.data || response?.data || response;

    // ✅ BETTER: Upload new galleries separately (preserves existing ones)
    if (galleryImages.length > 0) {
      // Remove galleries from formDataToSend first
      // Then upload separately
      for (const file of galleryImages) {
        const galleryFormData = new FormData();
        galleryFormData.append("image", file);
        
        try {
          await apiClient.postFormData(
            `/admin/events/${id}/galleries`,
            galleryFormData
          );
        } catch (galleryError) {
          console.error("Failed to upload gallery image:", galleryError);
          // Continue with other images
        }
      }
    }

    setGalleryImages([]);
    
    sonnerToast.success("Event updated", {
      description: "Your changes have been saved.",
    });

    // Refresh event data
    const refreshResponse = await apiClient.get(`/admin/events/${id}`);
    const refreshedEvent =
      refreshResponse?.data?.data || refreshResponse?.data || refreshResponse;

    if (refreshedEvent?.galleries) {
      const galleryUrls = refreshedEvent.galleries.map((img) => 
        img?.image_url || img?.imageUrl || img?.url || ""
      ).filter(Boolean);
      setGalleryPreviews(galleryUrls);
    }

    router.push("/admin/events");
  } catch (err) {
    const errorMessage =
      err?.response?.data?.message ||
      err?.message ||
      "An unknown error occurred";
    sonnerToast.error("Error", {
      description: `Failed to update event: ${errorMessage}`,
    });
  } finally {
    setUploading(false);
  }
};
```

## 📋 **Summary**

Your code is **mostly correct**, but:

1. ✅ **Format is correct** - `galleries[${index}][image]` matches backend
2. ⚠️ **Behavior issue** - Adding galleries will delete existing ones
3. ✅ **Status handling** - Correct lowercase conversion
4. ✅ **Date format** - Should work
5. ✅ **PUT method** - Correct approach

**Recommendation**: Upload new gallery images separately using the `/admin/events/{id}/galleries` endpoint to preserve existing galleries.


