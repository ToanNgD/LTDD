# 🎨 Frontend Setup - Vercel

Complete guide for deploying frontend to Vercel.

---

## 📋 Prerequisites

- [ ] GitHub account
- [ ] Vercel account (free at https://vercel.com)
- [ ] Frontend folder prepared (all HTML files)
- [ ] Environment variables ready

---

## 🔧 Setup Steps

### Step 1: Prepare Frontend Files

Ensure you have `frontend/` folder with:
```
frontend/
├── index.html
├── auth/
├── kitchen_staff_dashboard.html
├── admin_dashboard.html
├── assets/
│   ├── config.js        ← Has AppConfig class
│   ├── env-loader.js    ← Load environment
│   └── style.css
├── vercel.json          ← Vercel configuration
└── .env.production      ← Production config
```

### Step 2: Set Environment Variables (Local)

Create `frontend/.env.production`:
```env
VITE_API_URL=https://api.yourdomain.com
VITE_APP_ENV=production
VITE_APP_NAME=Hệ Thống Quản Lý Bếp Ăn CPC1
```

### Step 3: Create vercel.json

In `frontend/` folder:
```json
{
  "buildCommand": "true",
  "outputDirectory": ".",
  "headers": [
    {
      "source": "/(.*)",
      "headers": [
        {
          "key": "Cache-Control",
          "value": "public, max-age=3600"
        }
      ]
    }
  ]
}
```

### Step 4: Upload to GitHub

```bash
cd frontend
git init
git add .
git commit -m "Initial frontend commit"
git remote add origin https://github.com/YOUR-USERNAME/qlba-frontend.git
git branch -M main
git push -u origin main
```

### Step 5: Import in Vercel

1. Go to https://vercel.com/dashboard
2. Click "Import Project"
3. Paste GitHub URL or upload folder
4. Select `frontend/` as root directory
5. Click "Import"

### Step 6: Set Environment Variables (Vercel)

In Vercel Dashboard → Settings → Environment Variables:

```
Name: VITE_API_URL
Value: https://YOUR-CLOUD-RUN-URL
Environment: Production

Name: VITE_APP_ENV
Value: production
Environment: Production
```

### Step 7: Deploy

Click "Deploy" button in Vercel

✅ **Result:** Frontend is live!

---

## 🌐 Add Custom Domain (Optional)

### On Vercel
1. Settings → Domains
2. Add your domain
3. Copy DNS records

### On Your Domain Registrar
1. Add DNS records provided by Vercel
2. Wait for propagation (5-30 min)

### Update API URL
If using custom domain:
```
Update VITE_API_URL to: https://api.yourdomain.com
Redeploy in Vercel
```

---

## 🔄 After Deployment

### Test Frontend
```javascript
// Open browser console
console.log(AppConfig.apiUrl)
// Should show: https://YOUR-CLOUD-RUN-URL

await apiCall('db_status.php')
// Should return: {status: 'success', ...}
```

### Check Logs
- Vercel Dashboard → Deployments → Logs
- Browser Console (F12) for JavaScript errors
- Network Tab for API calls

### Update Code
```bash
# Make changes
git add .
git commit -m "Update description"
git push

# Vercel auto-deploys!
```

---

## 📝 Environment Variables Reference

| Name | Value | Example |
|------|-------|---------|
| VITE_API_URL | Backend URL | https://api.yourdomain.com |
| VITE_APP_ENV | dev or prod | production |
| VITE_APP_NAME | App display name | Hệ Thống Quản Lý Bếp |

---

## 🔒 Security Checklist

- [ ] Never commit `.env.production` to git
- [ ] Use .gitignore to exclude `.env*` files
- [ ] Don't put secrets in JavaScript
- [ ] Only API URL in environment variables
- [ ] Use HTTPS for all API calls

---

## 🆘 Troubleshooting

### Blank Page
- Check Vercel logs
- Check browser console for errors
- Verify HTML files copied to frontend/

### API 404
- Check API_URL environment variable
- Verify backend is deployed
- Check CORS headers

### Environment Variables Not Working
- Make sure redeployed after setting variables
- Check variable names match (VITE_ prefix)
- Try rebuilding in Vercel

---

## ✅ Success Indicators

- ✅ Frontend loads without errors
- ✅ AppConfig.apiUrl returns correct URL
- ✅ API calls return data
- ✅ Login works
- ✅ Dashboard displays data

---

## 📞 Helpful Links

- [Vercel Documentation](https://vercel.com/docs)
- [Environment Variables](https://vercel.com/docs/projects/environment-variables)
- [Custom Domains](https://vercel.com/docs/concepts/projects/domains)
- [Troubleshooting](https://vercel.com/docs/troubleshooting)

---

## 🎯 Next Steps

- [03-BACKEND_SETUP.md](03-BACKEND_SETUP.md) - Setup backend
- [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md) - Verify everything
- [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) - Fix issues
