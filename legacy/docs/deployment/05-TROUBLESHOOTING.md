# 🆘 Troubleshooting Guide

Solutions for common deployment issues.

---

## 🔍 Diagnosis Steps

Before checking specific issues:

1. **Check Browser Console (F12)**
   - Look for red errors
   - Check Network tab for failed requests
   
2. **Check Backend Logs**
   ```bash
   gcloud logging read --tail --format=json
   ```

3. **Check Frontend Logs**
   - Vercel Dashboard → Deployments → Logs

4. **Test API Directly**
   ```bash
   curl https://YOUR-CLOUD-RUN-URL/db_status.php
   ```

5. **Test Configuration**
   ```javascript
   // In browser console
   console.log(window.ENV)
   console.log(AppConfig.apiUrl)
   ```

---

## ❌ Common Issues & Solutions

### Issue 1: CORS Error in Browser

**Error:**
```
Access to fetch at 'https://api.yourdomain.com' 
from origin 'https://yourdomain.vercel.app' 
has been blocked by CORS policy
```

**Causes:**
- Backend CORS headers missing
- Frontend domain not in whitelist
- Preflight request failing

**Fix:**
1. Check `backend/public/index.php` has CORS headers:
   ```php
   $allowed_origins = [
       'https://yourdomain.vercel.app',
       'https://yourdomain.com',
       ...
   ];
   ```

2. Redeploy backend:
   ```bash
   gcloud run deploy meal-system-api --source backend
   ```

3. Clear browser cache (Ctrl+Shift+Delete)

4. Test CORS:
   ```bash
   curl -H "Origin: https://yourdomain.vercel.app" \
        https://your-cloud-run-url/db_status.php
   ```

---

### Issue 2: API Returns 404

**Error:**
```
GET https://your-cloud-run-url/get_menu_list.php 404
```

**Causes:**
- Endpoint doesn't exist
- Wrong URL format
- Routing misconfiguration

**Fix:**
1. Verify file exists:
   ```bash
   gcloud run exec meal-system-api \
     -- ls api/get_menu_list.php
   ```

2. Check URL format:
   - Should be: `https://cloud-run-url/get_menu_list.php`
   - NOT: `https://cloud-run-url/api/get_menu_list.php`

3. Verify `public/index.php` routing:
   ```php
   $api_file = __DIR__ . '/../api/' . $request_path . '.php';
   if (file_exists($api_file)) {
       include $api_file;
   }
   ```

4. Redeploy backend

---

### Issue 3: Database Connection Error

**Error:**
```
PDOException: SQLSTATE[HY000]: General error: 2006 
MySQL has gone away
```

**Causes:**
- Database not running
- Wrong credentials
- Wrong host
- Network connectivity issue

**Fix:**
1. Check Cloud SQL instance:
   ```bash
   gcloud sql instances list
   gcloud sql instances describe meal-db-instance
   ```

2. Verify credentials in `.env.production`:
   ```bash
   # Get instance IP
   gcloud sql instances describe meal-db-instance \
     --format='value(ipAddresses[0].ipAddress)'
   ```

3. Test connection locally:
   ```bash
   mysql -h INSTANCE-IP -u root -p meal_db
   ```

4. Check firewall rules (if using private IP):
   ```bash
   # Cloud SQL should use Cloud SQL Proxy
   # If public IP, add Cloud Run IP to whitelist
   ```

5. Update `.env.production` with correct values

6. Redeploy backend

---

### Issue 4: Frontend Shows Blank Page

**Symptoms:**
- Page loads but shows nothing
- No content visible

**Causes:**
- HTML not copied to frontend/
- Build failed in Vercel
- JavaScript error

**Fix:**
1. Check Vercel logs:
   - Dashboard → Deployments → click deployment → Logs

2. Verify HTML files in frontend/:
   ```bash
   ls -la frontend/*.html
   ```

3. Check browser console (F12):
   - Any JavaScript errors?
   - Check Network tab for failed requests

4. Test locally:
   ```bash
   # Open frontend/index.html in browser
   # Should show content
   ```

5. Redeploy in Vercel (click "Redeploy")

---

### Issue 5: API URL Wrong in Frontend

**Symptom:**
```javascript
console.log(AppConfig.apiUrl)
// Shows: http://localhost/... instead of cloud-run-url
```

**Causes:**
- Environment variable not set
- env-loader.js not loading
- Wrong variable name

**Fix:**
1. Check Vercel environment variables:
   - Settings → Environment Variables
   - Verify `VITE_API_URL` is set correctly
   - Check it's in right environment (Production)

2. Verify env-loader.js in HTML:
   ```html
   <script src="assets/env-loader.js"></script>
   <script src="assets/config.js"></script>
   ```

3. Redeploy frontend after setting variables:
   ```
   Vercel Dashboard → Deployments → click "Redeploy"
   ```

4. Clear browser cache and reload

---

### Issue 6: Login Not Working

**Error:**
- Login button does nothing
- Credentials rejected
- No error message

**Causes:**
- API call failing
- Wrong credentials
- Database issue
- Session issue

**Fix:**
1. Check if user exists in database:
   ```bash
   gcloud sql connect meal-db-instance --user=root
   SELECT * FROM users WHERE username='test';
   ```

2. Test API call in console:
   ```javascript
   const result = await apiCall('auth.php', {
       method: 'POST',
       body: {
           username: 'test',
           password: 'password'
       }
   });
   console.log(result);
   ```

3. Check backend logs:
   ```bash
   gcloud logging read --tail --limit=50
   ```

4. Verify credentials are correct:
   - Check user table exists
   - Check password field exists
   - Try default user if exists

---

### Issue 7: Menu Operations Failing

**Error:**
- Can't save menu
- Can't submit menu
- Error messages from backend

**Causes:**
- API endpoint issue
- Database validation
- Permission issue

**Fix:**
1. Check API response:
   ```javascript
   const result = await apiCall('save_menu.php', {
       method: 'POST',
       body: {
           menu_date: '2024-01-01',
           lunch: 'Test',
           dinner: 'Test'
       }
   });
   console.log(result);
   ```

2. Check backend logs for SQL errors:
   ```bash
   gcloud logging read --tail
   ```

3. Verify database tables exist:
   ```bash
   gcloud sql connect meal-db-instance --user=root
   SHOW TABLES;
   ```

4. Import schema if tables missing:
   ```bash
   gcloud sql import sql meal-db-instance \
     gs://bucket/schema.sql --database=meal_db
   ```

---

### Issue 8: Timeout Errors

**Error:**
```
Timeout: request did not complete within 30 seconds
```

**Causes:**
- Slow database query
- Large file processing
- Cloud Run resources insufficient

**Fix:**
1. Increase Cloud Run memory:
   ```bash
   gcloud run deploy meal-system-api \
     --memory=2Gi \
     --region us-central1
   ```

2. Check database performance:
   ```bash
   # Check slow queries in Cloud SQL
   gcloud sql operations list
   ```

3. Optimize queries in API files

4. Increase timeout in frontend (if needed):
   ```javascript
   await apiCall('endpoint.php', {
       timeout: 60000  // 60 seconds
   });
   ```

---

### Issue 9: Files Not Uploading

**Error:**
```
Failed to upload file
File size exceeds limit
```

**Causes:**
- Upload size limit too small
- Wrong permission
- Disk full

**Fix:**
1. Check `UPLOAD_MAX_SIZE` in `.env.production`:
   ```env
   UPLOAD_MAX_SIZE=10000000  # 10MB
   ```

2. Create uploads directory:
   ```bash
   mkdir -p backend/uploads
   chmod 755 backend/uploads
   ```

3. Check Cloud Run disk space:
   ```bash
   gcloud run describe meal-system-api --region us-central1
   ```

4. Increase max if needed

---

### Issue 10: Environment Variables Not Working

**Problem:**
- Variables defined but not used
- Wrong values in app

**Causes:**
- Variable name mismatch
- Not redeployed
- Wrong environment selected

**Fix:**
1. Check variable names in Vercel:
   - Frontend uses: `VITE_API_URL`
   - NOT: `API_URL` or `API_BASE_URL`

2. Redeploy after changing:
   - Vercel: Click "Redeploy"
   - Cloud Run: `gcloud run deploy ...`

3. Verify values:
   ```javascript
   console.log(process.env.VITE_API_URL)
   console.log(AppConfig.apiUrl)
   ```

---

## 🔧 Testing Commands

```bash
# Test API connectivity
curl https://your-cloud-run-url/db_status.php

# Test with headers
curl -H "Origin: https://yourdomain.vercel.app" \
     https://your-cloud-run-url/db_status.php -v

# View logs
gcloud logging read --tail
gcloud logging read "resource.service=meal-system-api" --limit 50

# SSH to database
gcloud sql connect meal-db-instance --user=root

# Check deployment
gcloud run describe meal-system-api --region us-central1

# View Vercel logs
# Dashboard → Deployments → [select] → Logs
```

---

## 📊 Browser DevTools Debugging

### Console Errors
1. Open DevTools (F12)
2. Go to Console tab
3. Look for red errors
4. Click to see full error message

### Network Errors
1. Go to Network tab
2. Refresh page
3. Look for failed requests (red X)
4. Click request to see:
   - Response status
   - Response body
   - Headers
   - Timing

### Local Storage
1. Go to Application tab
2. Click Storage → Local Storage
3. Check `API_URL` is set
4. Check other values

### Environment Variables
```javascript
console.log(window.ENV)
console.log(window.AppConfig)
console.log(AppConfig.apiUrl)
```

---

## 🆘 Still Stuck?

1. **Check logs first**
   - Google Cloud: `gcloud logging read --tail`
   - Vercel: Dashboard → Logs
   - Browser: DevTools Console

2. **Try curl test**
   ```bash
   curl https://YOUR-API-URL/db_status.php
   ```

3. **Check FAQ above**
   - Find similar symptom
   - Follow fix steps

4. **Read related docs**
   - [03-BACKEND_SETUP.md](03-BACKEND_SETUP.md)
   - [02-FRONTEND_SETUP.md](02-FRONTEND_SETUP.md)

5. **Contact support**
   - Google Cloud Support
   - Vercel Support
   - Your development team

---

## 📚 Helpful Resources

- [Google Cloud Logs Explorer](https://cloud.google.com/logging/docs)
- [Vercel Debugging](https://vercel.com/docs/troubleshooting)
- [Cloud Run Troubleshooting](https://cloud.google.com/run/docs/troubleshooting)
- [MySQL Documentation](https://dev.mysql.com/doc/)

---

## 🎯 Common Fixes Summary

| Issue | Quick Fix |
|-------|-----------|
| CORS Error | Add domain to whitelist in public/index.php |
| API 404 | Remove `/api/` from URL |
| DB Connection | Check instance IP and credentials |
| Blank Page | Check Vercel logs, redeploy |
| API URL Wrong | Set VITE_API_URL in Vercel, redeploy |
| Login Fails | Check user exists, test API call |
| Menu Can't Save | Check database, see backend logs |
| Timeout | Increase Cloud Run memory |
| Upload Fails | Check UPLOAD_MAX_SIZE setting |
| Env Vars Not Work | Verify names, redeploy |

---

## 💪 You Got This!

Most issues are common and have simple fixes. Check the error, find it above, follow the fix steps.

If stuck, take a break and come back fresh! 🍵
