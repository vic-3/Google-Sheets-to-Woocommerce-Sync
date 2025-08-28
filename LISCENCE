# 🔗 WooCommerce Google Sheets Sync Pro v3.0

**The most advanced WordPress plugin for syncing WooCommerce products with Google Sheets**

Transform your product management workflow with bi-directional synchronization, multiple image upload methods, and real-time updates between your WooCommerce store and Google Sheets.

---

## 🚀 Features

### ✨ **Core Functionality**
- **Bi-directional Sync**: Changes flow seamlessly between WordPress and Google Sheets
- **Real-time Updates**: Instant sync when your spreadsheet changes (webhook support)
- **Automatic Scheduling**: Hourly background sync keeps everything up-to-date
- **Manual Control**: One-click sync buttons for immediate updates
- **Error Handling**: Comprehensive error reporting and recovery

### 🖼️ **Advanced Image Management**
Choose from 4 different image upload methods:

1. **🔗 Image URLs** - Direct links to hosted images
2. **📁 Google Drive Integration** - Upload to Drive, sync by file ID (Recommended)
3. **💾 Base64 Encoding** - Embed images directly in spreadsheet cells
4. **📋 Reference Images Sheet** - Centralized image management

### 📊 **Complete Product Data Support**
- Basic info: Name, description, price, SKU
- Inventory: Stock quantity, stock status
- SEO: Categories, tags, featured products
- Physical: Weight, dimensions (length/width/height)
- Advanced: Sale prices, product status, timestamps

### 🎛️ **Professional Admin Dashboard**
- **Status Cards**: Connection status, last sync time, products count
- **Configuration Wizard**: Step-by-step setup guide
- **Visual Helpers**: Dynamic column guides based on image method
- **Quick Actions**: Test connection, create samples, sync operations
- **Real-time Feedback**: Live status updates during operations

---

## 📋 Requirements

- **WordPress**: 5.0 or higher
- **WooCommerce**: 5.0 or higher
- **PHP**: 7.4 or higher
- **Google Account**: For Sheets API access
- **SSL Certificate**: Recommended for webhook security

---

## ⚡ Quick Start

### 1. **Google API Setup** (5 minutes)
```bash
1. Go to Google Cloud Console (console.cloud.google.com)
2. Create new project or select existing
3. Enable "Google Sheets API" and "Google Drive API"
4. Go to Credentials → Create Credentials → API Key
5. Copy your API key
```

### 2. **Plugin Installation**
```bash
1. Upload plugin folder to /wp-content/plugins/
2. Activate through WordPress admin
3. Go to Settings → Google Sheets Sync Pro
```

### 3. **Basic Configuration**
```bash
✅ Google API Key: [Your API key]
✅ Spreadsheet ID: [From your Google Sheets URL]
✅ Image Method: Google Drive File IDs (recommended)
✅ Sync Direction: Bi-directional
✅ Auto Sync: Enabled
```

### 4. **Create Your Sheet**
Click **"Create Sample Sheet"** in the dashboard to get started with the correct format.

---

## 📊 Google Sheets Format

### **Required Columns**
| Column | Type | Description |
|--------|------|-------------|
| `name` | Text | Product name |
| `price` | Number | Regular price |

### **Optional Columns**
| Column | Type | Description |
|--------|------|-------------|
| `product_id` | Number | WordPress ID (auto-filled) |
| `description` | Text | Full product description |
| `short_description` | Text | Short description |
| `sku` | Text | Product SKU |
| `sale_price` | Number | Sale price |
| `stock_quantity` | Number | Inventory count |
| `stock_status` | Text | `instock`, `outofstock`, `onbackorder` |
| `categories` | Text | Comma-separated categories |
| `tags` | Text | Comma-separated tags |
| `weight` | Number | Product weight |
| `dimensions_length` | Number | Length dimension |
| `dimensions_width` | Number | Width dimension |
| `dimensions_height` | Number | Height dimension |
| `status` | Text | `publish`, `draft`, `private` |
| `featured` | Text | `yes` or `no` |
| `last_updated` | DateTime | Auto-filled timestamp |

### **Image Columns** (varies by method)

#### 🔗 **URL Method**
| Column | Example |
|--------|---------|
| `image_url` | `https://example.com/main-image.jpg` |
| `gallery_urls` | `https://example.com/img1.jpg, https://example.com/img2.jpg` |

#### 📁 **Google Drive Method**
| Column | Example |
|--------|---------|
| `image_id` | `1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms` |
| `gallery_ids` | `1ABC123..., 1DEF456..., 1GHI789...` |

#### 💾 **Base64 Method**
| Column | Example |
|--------|---------|
| `image_base64` | `data:image/jpeg;base64,/9j/4AAQSkZJRg...` |
| `gallery_base64` | `data:image/jpeg;base64,..., data:image/png;base64,...` |

#### 📋 **Reference Method**
| Column | Example |
|--------|---------|
| `image_name` | `product1-main, product1-gallery1, product1-gallery2` |

---

## 🖼️ Image Upload Methods Explained

### 🏆 **Recommended: Google Drive Integration**

**Why it's the best:**
- ✅ No external hosting needed
- ✅ Unlimited storage (within Google Drive limits)
- ✅ Automatic optimization
- ✅ Version control
- ✅ Easy sharing and collaboration

**How to use:**
1. Upload images to Google Drive
2. Right-click image → "Get link" → Copy file ID from URL
3. Paste file ID in your sheet's `image_id` column
4. For galleries, use comma-separated file IDs

**Example Google Drive URL:**
```
https://drive.google.com/file/d/1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms/view
                                    ↑ This is your file ID ↑
```

### 🔗 **Image URLs**
**Best for:** Existing hosted images, CDN integration
- Use direct links to images
- Ensure images are publicly accessible
- Works with any image hosting service

### 💾 **Base64 Encoding**
**Best for:** Small images, complete self-containment
- Embed images directly in spreadsheet
- No external dependencies
- Good for logos, icons, small product images

### 📋 **Reference Images Sheet**
**Best for:** Large inventories, centralized image management
- Create separate "Images" sheet
- Columns: `image_name`, `image_url`, `alt_text`, `description`
- Reference by name in main Products sheet

---

## 🔔 Real-time Updates Setup

For instant updates when your Google Sheet changes:

### **Google Apps Script Setup**
1. In your Google Sheet: **Extensions → Apps Script**
2. Delete default code and paste:

```javascript
function onEdit(e) {
  // Only trigger on Products sheet changes
  if (e.source.getActiveSheet().getName() !== 'Products') return;
  
  var webhookUrl = 'YOUR_WEBHOOK_URL_FROM_PLUGIN_DASHBOARD';
  
  try {
    UrlFetchApp.fetch(webhookUrl, {
      method: 'POST',
      payload: {
        'range': e.range.getA1Notation(),
        'sheet': e.source.getActiveSheet().getName(),
        'trigger': 'sheet_edit'
      }
    });
  } catch (error) {
    console.log('Webhook failed:', error);
  }
}
```

3. Save the script
4. Your WordPress site now updates instantly when you change the sheet!

---

## ⚙️ Configuration Options

### **Sync Direction**
- **Sheets → WordPress**: Changes only flow from Google Sheets
- **WordPress → Sheets**: Changes only flow from WordPress  
- **Bi-directional**: Changes sync both ways (recommended)

### **Auto Sync**
- **Enabled**: Automatic hourly synchronization
- **Disabled**: Manual sync only

### **Image Method**
Choose based on your workflow and technical requirements.

---

## 🚨 Troubleshooting

### **Common Issues**

#### ❌ "Connection failed" error
**Solution:**
1. Verify API key is correct
2. Ensure Google Sheets API is enabled
3. Check spreadsheet is accessible
4. Confirm spreadsheet ID is correct

#### ❌ "No data found" error
**Solution:**
1. Verify sheet name matches configuration
2. Ensure first row contains column headers
3. Check sheet has actual data rows
4. Confirm sheet is not empty

#### ❌ Images not uploading
**Solutions by method:**
- **URLs**: Ensure images are publicly accessible, check for HTTPS
- **Google Drive**: Verify file IDs are correct, enable Google Drive API
- **Base64**: Check encoding format, ensure images aren't too large
- **Reference**: Verify Images sheet exists and is properly formatted

#### ❌ Products not syncing
**Solution:**
1. Check required columns exist (name, price)
2. Verify data formats (numbers for prices, etc.)
3. Test connection first
4. Check error logs in sync status

### **Debug Mode**
Enable WordPress debug mode for detailed error logging:
```php
// Add to wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

---

## 🔐 Security Best Practices

1. **API Key Security**
   - Never share your API key publicly
   - Restrict API key to specific IPs if possible
   - Regenerate keys periodically

2. **Webhook Security**
   - Use HTTPS for your WordPress site
   - The webhook URL includes a secret token
   - Monitor webhook logs for suspicious activity

3. **Sheet Access**
   - Use "Anyone with the link" for public data only
   - For sensitive data, use proper Google Workspace permissions
   - Regularly review sheet access permissions

---

## 📈 Performance Tips

### **For Large Inventories (1000+ products)**
1. **Batch Processing**: Plugin automatically batches large operations
2. **Scheduled Sync**: Use hourly auto-sync instead of real-time for huge sheets
3. **Image Optimization**: Use Google Drive method for automatic optimization
4. **Resource Limits**: Increase PHP memory limit if needed

### **Google API Quotas**
- **Read requests**: 100 per 100 seconds per user
- **Write requests**: 100 per 100 seconds per user
- Plugin automatically handles rate limiting

---

## 🆕 Changelog

### **Version 3.0.0** - Latest
- ✨ Complete dashboard redesign with visual guides
- 🖼️ Four different image upload methods
- 🔄 Enhanced bi-directional sync
- 📊 Real-time status cards and feedback
- 🎛️ Advanced configuration options
- 🔔 Improved webhook system
- 📋 Sample sheet generator
- 🐛 Numerous bug fixes and performance improvements

### **Version 2.0.0**
- 🔄 Bi-directional sync capabilities
- 🖼️ Google Drive image integration
- 🔔 Webhook support for real-time updates
- ⚙️ Advanced sync direction controls

### **Version 1.0.0**
- 🚀 Initial release
- 📊 Basic Google Sheets sync
- 🖼️ URL-based image handling
- ⏰ Scheduled sync functionality

---

## 🤝 Support & Contributing

### **Getting Help**
1. Check this README for common solutions
2. Test your configuration using the dashboard tools
3. Enable debug mode for detailed error logs
4. Check WordPress and plugin error logs

### **Feature Requests**
Have an idea for improvement? We'd love to hear it!

### **Bug Reports**
Found a bug? Please include:
- WordPress version
- WooCommerce version
- Plugin version
- Steps to reproduce
- Error messages
- Browser console errors (if applicable)

---

## 📄 License

This plugin is released under the GPL v2 license. You are free to use, modify, and distribute it according to the terms of the license.

---

## 🙏 Credits

Built with ❤️ for the WordPress and WooCommerce community.

**Technologies used:**
- Google Sheets API v4
- Google Drive API v3
- WordPress REST API
- WooCommerce REST API
- jQuery for admin interactions

---

**Ready to transform your product management workflow?** Install the plugin and follow the Quick Start guide above!

---

*Last updated: Version 3.0.0*