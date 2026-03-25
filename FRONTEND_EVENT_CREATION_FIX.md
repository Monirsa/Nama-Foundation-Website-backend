# Fix: 500 Internal Server Error - Event Creation

## 🔴 **Issues Found in Your Code**

1. **Wrong gallery upload endpoint** - Using `/gallery` instead of `/galleries`
2. **Wrong gallery upload format** - `addGallery` only accepts ONE image at a time
3. **Extra fields** - Sending `eventType` and `topics` which aren't in the Event model
4. **Better approach** - Upload galleries during event creation instead of separately

## ✅ **Fixed Code**

Here's the corrected version of your event creation code:

```javascript
"use client";

import { useState, useEffect } from "react";
import { useRouter } from "next/navigation";
import { ArrowLeft, Save, X } from "lucide-react";
import { apiClient } from "@/lib/api-client";
import { authService } from "@/services/auth";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { StatusBadge } from "@/components/ui/status-badge";
import { useToast } from "@/hooks/use-toast";
import dynamic from "next/dynamic";

const EventDescriptionEditor = dynamic(
  () => import("../../component/EventDescriptionEditor"),
  { ssr: false }
);

export default function NewEventPage() {
  const router = useRouter();
  const { toast } = useToast();
  const currentStatus = "DRAFT";

  const [formData, setFormData] = useState({
    title: "",
    description: "",
    short_description: "",
    start_date: "",
    end_date: "",
    location: "",
    status: "draft",
  });

  const [errors, setErrors] = useState({});
  const [uploading, setUploading] = useState(false);

  // File handling
  const [featuredImage, setFeaturedImage] = useState(null);
  const [featuredImagePreview, setFeaturedImagePreview] = useState("");
  const [galleryImages, setGalleryImages] = useState([]);
  const [galleryPreviews, setGalleryPreviews] = useState([]);

  // Initialize token when component mounts
  useEffect(() => {
    const token = authService.getStoredToken();
    if (token) {
      apiClient.setToken(token);
    } else {
      router.push("/login");
    }
  }, [router]);

  const handleInputChange = (field, value) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
    if (errors[field]) {
      setErrors((prev) => ({ ...prev, [field]: "" }));
    }
  };

  const validateForm = () => {
    const newErrors = {};
    if (!formData.title.trim()) newErrors.title = "Title is required";
    if (!formData.description.trim())
      newErrors.description = "Description is required";
    if (!formData.start_date) newErrors.start_date = "Start date is required";
    if (!formData.end_date) newErrors.end_date = "End date is required";
    if (!formData.location.trim()) newErrors.location = "Location is required";

    // Validate that end date is after start date
    if (formData.start_date && formData.end_date) {
      const startDate = new Date(formData.start_date);
      const endDate = new Date(formData.end_date);
      if (endDate <= startDate) {
        newErrors.end_date = "End date must be after start date";
      }
    }

    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const handleFeaturedImageChange = (e) => {
    const file = e.target.files?.[0];
    if (file) {
      setFeaturedImage(file);
      setFeaturedImagePreview(URL.createObjectURL(file));
    }
  };

  const handleGalleryImagesChange = (e) => {
    const files = Array.from(e.target.files || []);
    if (files.length > 0) {
      setGalleryImages(files);
      setGalleryPreviews(files.map((file) => URL.createObjectURL(file)));
    }
  };

  const removeGalleryAt = (idx) => {
    setGalleryImages((prev) => prev.filter((_, i) => i !== idx));
    setGalleryPreviews((prev) => prev.filter((_, i) => i !== idx));
  };

  // ✅ FIXED: Upload galleries during event creation
  const handleSave = async () => {
    if (!validateForm()) {
      toast({
        title: "Validation Error",
        description: "Please fix the errors in the form",
        variant: "destructive",
      });
      return;
    }

    setUploading(true);
    try {
      // Create FormData for the request
      const formDataToSend = new FormData();

      // Add text fields
      formDataToSend.append("title", formData.title);
      formDataToSend.append("description", formData.description);
      formDataToSend.append("short_description", formData.short_description || "");

      // Format dates properly for backend (YYYY-MM-DD HH:MM:SS or ISO format)
      const startDate = formData.start_date
        ? new Date(formData.start_date).toISOString().slice(0, 19).replace('T', ' ')
        : "";
      const endDate = formData.end_date
        ? new Date(formData.end_date).toISOString().slice(0, 19).replace('T', ' ')
        : "";

      // Add date fields to FormData
      if (startDate) formDataToSend.append("start_date", startDate);
      if (endDate) formDataToSend.append("end_date", endDate);
      if (formData.location)
        formDataToSend.append("location", formData.location);

      // ✅ FIXED: Use form status or default to "draft", ensure lowercase
      const statusValue = (formData.status || "draft").toLowerCase();
      formDataToSend.append("status", statusValue);

      // Add featured image if available
      if (featuredImage) {
        formDataToSend.append("featured_image", featuredImage);
      }

      // ✅ FIXED: Add gallery images in the correct format
      // The API expects: galleries[0][image], galleries[1][image], etc.
      if (galleryImages.length > 0) {
        galleryImages.forEach((file, index) => {
          formDataToSend.append(`galleries[${index}][image]`, file);
          // Optional: add alt_text if you have it
          // formDataToSend.append(`galleries[${index}][alt_text]`, "Gallery image");
        });
      }

      // Create the event via API
      const response = await apiClient.postFormData(
        "/admin/events",
        formDataToSend
      );

      const created = response?.data || response;

      toast({
        title: "Event created",
        description: `Event created successfully${galleryImages.length > 0 ? ` with ${galleryImages.length} gallery image${galleryImages.length === 1 ? '' : 's'}` : ''}.`,
      });

      router.push("/admin/events");
    } catch (err) {
      console.error("Error creating event:", err);
      toast({
        title: "Error",
        description:
          "Failed to create event. " +
          (err?.message ? `Details: ${err.message}` : "Please try again."),
        variant: "destructive",
      });
    } finally {
      setUploading(false);
    }
  };

  // ✅ FIXED: Publish handler with galleries
  const handlePublish = async () => {
    if (!validateForm()) {
      toast({
        title: "Validation Error",
        description: "Please fix the errors before publishing",
        variant: "destructive",
      });
      return;
    }

    setUploading(true);
    try {
      // Format dates properly for backend
      const startDate = formData.start_date
        ? new Date(formData.start_date).toISOString().slice(0, 19).replace('T', ' ')
        : "";
      const endDate = formData.end_date
        ? new Date(formData.end_date).toISOString().slice(0, 19).replace('T', ' ')
        : "";

      // Create FormData for the request
      const formDataToSend = new FormData();
      formDataToSend.append("title", formData.title);
      formDataToSend.append("description", formData.description);
      if (formData.short_description)
        formDataToSend.append("short_description", formData.short_description);
      if (startDate) formDataToSend.append("start_date", startDate);
      if (endDate) formDataToSend.append("end_date", endDate);
      if (formData.location)
        formDataToSend.append("location", formData.location);
      
      // ✅ FIXED: Set status to published
      formDataToSend.append("status", "published");

      // Add featured image if available
      if (featuredImage) {
        formDataToSend.append("featured_image", featuredImage);
      }

      // ✅ FIXED: Add gallery images in the correct format
      if (galleryImages.length > 0) {
        galleryImages.forEach((file, index) => {
          formDataToSend.append(`galleries[${index}][image]`, file);
        });
      }

      // Create the event via API
      const response = await apiClient.postFormData(
        "/admin/events",
        formDataToSend
      );

      const created = response?.data || response;

      toast({
        title: "Event published",
        description: `The event has been published successfully${galleryImages.length > 0 ? ` with ${galleryImages.length} gallery image${galleryImages.length === 1 ? '' : 's'}` : ''}.`,
      });

      router.push("/admin/events");
    } catch (err) {
      console.error("Error publishing event:", err);
      toast({
        title: "Error",
        description:
          "Failed to create event. " + (err?.message || "Please try again."),
        variant: "destructive",
      });
    } finally {
      setUploading(false);
    }
  };

  return (
    <div className="p-6 max-w-4xl mx-auto space-y-6">
      {/* ... rest of your JSX remains the same ... */}
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <Button
            variant="ghost"
            onClick={() => router.push("/admin/events")}
            className="p-2"
          >
            <ArrowLeft className="h-4 w-4" />
          </Button>
          <div>
            <h1 className="text-2xl font-bold text-foreground">Create Event</h1>
            <p className="text-muted-foreground">
              Add a new event and upload gallery images.
            </p>
          </div>
        </div>

        <div className="flex items-center space-x-3">
          <StatusBadge status={currentStatus} />
          <Button onClick={handleSave} disabled={uploading}>
            <Save className="mr-2 h-4 w-4" />
            {uploading ? "Saving..." : "Save"}
          </Button>
        </div>
      </div>

      {/* ... rest of your form JSX ... */}
    </div>
  );
}
```

## 🔧 **Key Changes Made**

### 1. **Removed Separate Gallery Upload Function**
The `uploadGalleryImages` function was removed because:
- The API endpoint `/admin/events/{eventId}/gallery` doesn't exist (should be `/galleries`)
- The `addGallery` endpoint only accepts ONE image at a time
- **Better approach**: Upload galleries during event creation

### 2. **Fixed Gallery Upload Format**
Changed from:
```javascript
// ❌ WRONG
galleryFormData.append("gallery_images[]", file);
```

To:
```javascript
// ✅ CORRECT
formDataToSend.append(`galleries[${index}][image]`, file);
```

### 3. **Removed Extra Fields**
Removed `eventType` and `topics` because they're not in the Event model. If you need them, store them in `metadata`:
```javascript
// If you need to store eventType and topics
const metadata = {
  eventType: formData.eventType,
  topics: formData.topics
};
formDataToSend.append("metadata", JSON.stringify(metadata));
```

### 4. **Fixed Date Format**
Changed to use `YYYY-MM-DD HH:MM:SS` format:
```javascript
// ✅ CORRECT
const startDate = formData.start_date
  ? new Date(formData.start_date).toISOString().slice(0, 19).replace('T', ' ')
  : "";
```

### 5. **Simplified Success Messages**
Removed the separate gallery upload logic and combined everything into one request.

## 📋 **Alternative: Upload Galleries After Event Creation**

If you prefer to upload galleries separately, here's the corrected function:

```javascript
// ✅ FIXED: Upload galleries one by one after event creation
const uploadGalleryImages = async (eventId) => {
  if (!eventId || galleryImages.length === 0) {
    return { ok: true };
  }

  try {
    // Upload each image separately
    for (let i = 0; i < galleryImages.length; i++) {
      const galleryFormData = new FormData();
      galleryFormData.append("image", galleryImages[i]);
      // Optional: add alt_text
      // galleryFormData.append("alt_text", `Gallery image ${i + 1}`);

      await apiClient.postFormData(
        `/admin/events/${eventId}/galleries`, // ✅ FIXED: Use /galleries (plural)
        galleryFormData
      );
    }

    setGalleryImages([]);
    setGalleryPreviews([]);

    return { ok: true };
  } catch (error) {
    console.error("Gallery upload error:", error);
    return { ok: false, message: error.message };
  }
};
```

## 🧪 **Testing**

After making these changes, test the event creation:

1. Create an event without images - should work
2. Create an event with featured image - should work
3. Create an event with gallery images - should work
4. Create an event with both featured and gallery images - should work

## 📝 **Summary of Fixes**

1. ✅ Upload galleries during event creation (recommended)
2. ✅ Use correct gallery format: `galleries[0][image]`, `galleries[1][image]`, etc.
3. ✅ Removed `eventType` and `topics` (not in Event model)
4. ✅ Fixed date format to `YYYY-MM-DD HH:MM:SS`
5. ✅ Ensure status is lowercase: `"draft"`, `"published"`, or `"cancelled"`

The 500 error should be resolved now!


