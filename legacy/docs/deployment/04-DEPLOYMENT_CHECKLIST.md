# ✅ Deployment Checklist

Use this checklist to track your deployment progress and verify everything works.

---

## 📋 Pre-Deployment (Before You Start)

- [ ] Read Quick Start: 01-QUICK_START.md
- [ ] GitHub account created
- [ ] Vercel account created
- [ ] Google Cloud account created
- [ ] Domain name ready (optional)
- [ ] Backup existing database
- [ ] All team members notified

---

## 🔧 Backend Deployment (Google Cloud)

### Google Cloud Setup
- [ ] Create Google Cloud project
- [ ] Enable Cloud Run API
- [ ] Enable Cloud SQL Admin API
- [ ] Create service account (if using)

### Cloud SQL Database
- [ ] Create MySQL 8.0 instance
- [ ] Set root password (strong)
- [ ] Create database: `meal_db`
- [ ] Get instance IP address
- [ ] Import schema (if exists)
- [ ] Verify database accessible

### Backend Configuration
- [ ] Create `backend/` folder
- [ ] Copy all api/ files
- [ ] Copy database/ folder
- [ ] Create `public/index.php` entry point
- [ ] Create `Dockerfile`
- [ ] Create `.env.production` with real values:
  - [ ] DB_HOST = instance IP
  - [ ] DB_PASS = database password
  - [ ] API_BASE_URL = domain
- [ ] Add .gitignore (exclude .env*)
- [ ] Push to GitHub

### Deploy Backend
- [ ] Install Google Cloud CLI
- [ ] Run: `gcloud auth login`
- [ ] Set project: `gcloud config set project YOUR-PROJECT-ID`
- [ ] Navigate to backend/ folder
- [ ] Run deploy command (see 03-BACKEND_SETUP.md)
- [ ] Wait for deployment complete
- [ ] Note Cloud Run URL
- [ ] Test: `curl https://YOUR-URL/db_status.php`
- [ ] Verify returns `{status: 'success'}`

---

## 🎨 Frontend Deployment (Vercel)

### Frontend Configuration
- [ ] Create `frontend/` folder
- [ ] Copy all HTML files
- [ ] Copy assets/ folder (with config.js, env-loader.js)
- [ ] Create `vercel.json` configuration
- [ ] Create `.env.production`:
  - [ ] VITE_API_URL = Cloud Run URL
  - [ ] VITE_APP_ENV = production
- [ ] Verify scripts in HTML <head>:
  - [ ] `<script src="assets/env-loader.js">`
  - [ ] `<script src="assets/config.js">`
- [ ] Add .gitignore (exclude .env*)
- [ ] Push to GitHub

### Vercel Setup
- [ ] Go to https://vercel.com
- [ ] Sign in with GitHub
- [ ] Import project
- [ ] Select `frontend/` as root
- [ ] Set Environment Variables in Vercel:
  - [ ] VITE_API_URL = your Cloud Run URL
  - [ ] VITE_APP_ENV = production
- [ ] Verify settings
- [ ] Click Deploy
- [ ] Wait for build complete
- [ ] Note Vercel URL
- [ ] Verify deployment successful

---

## 🧪 Testing & Verification

### Backend Verification
```bash
# Test API endpoint
curl https://YOUR-CLOUD-RUN-URL/db_status.php
# Should return: {"status":"success","message":"Database connected"}

# Check logs
gcloud logging read --tail

# Test specific endpoint
curl https://YOUR-CLOUD-RUN-URL/get_menu_list.php
```

- [ ] Backend responds to requests
- [ ] Database connection works
- [ ] API returns JSON responses
- [ ] No 404 errors
- [ ] No database errors in logs

### Frontend Verification
- [ ] Open Vercel URL in browser
- [ ] Page loads without errors
- [ ] Open DevTools (F12)
- [ ] Check Console tab for errors:
  - [ ] No red errors
  - [ ] No CORS warnings
  - [ ] No 404s
- [ ] In Console, run:
  ```javascript
  console.log(window.ENV)
  // Should show API_URL and other config
  console.log(AppConfig.apiUrl)
  // Should show Cloud Run URL
  ```

### Full Workflow Testing
- [ ] Login with credentials
  - [ ] Database has user?
  - [ ] Password correct?
- [ ] Navigate to different pages
  - [ ] No JS errors
  - [ ] Content loads
- [ ] Test data-dependent features:
  - [ ] View menu list (pagination works)
  - [ ] View dashboard (charts load)
  - [ ] Create/edit item (save works)
  - [ ] Generate report (export works)

### API Call Testing
In browser console:
```javascript
// Simple test
await apiCall('db_status.php')

// With parameters
await apiCall('get_menu_list.php?status=approved')

// POST request
await apiCall('save_menu.php', {
  method: 'POST',
  body: {menu_date: '2024-01-01', lunch: 'Test'}
})
```

- [ ] All API calls return data
- [ ] No CORS errors
- [ ] Errors handled properly

---

## 🌐 Custom Domain Setup (Optional)

### Vercel Domain
- [ ] Go to Vercel Settings → Domains
- [ ] Add: `yourdomain.com`
- [ ] Copy DNS records provided
- [ ] Add to your domain registrar
- [ ] Wait 5-30 minutes for propagation
- [ ] Verify domain points to Vercel

### Google Cloud Domain
- [ ] Point `api.yourdomain.com` to Cloud Run
- [ ] Update `VITE_API_URL` to `https://api.yourdomain.com`
- [ ] Redeploy frontend in Vercel

### DNS Verification
```bash
# Test domain resolution
nslookup yourdomain.com
nslookup api.yourdomain.com

# Should show Vercel and Cloud Run IPs respectively
```

---

## 🔐 Security Checklist

### Backend Security
- [ ] `.env.production` NOT in git
- [ ] Database password is strong (20+ chars)
- [ ] APP_DEBUG = false
- [ ] Only whitelisted origins in CORS
- [ ] Cloud SQL has private IP (no public access)
- [ ] Service account has limited permissions

### Frontend Security
- [ ] No hardcoded passwords
- [ ] `.env*` files in .gitignore
- [ ] All API calls use HTTPS
- [ ] Sensitive data not in localStorage
- [ ] Environment variables not exposed

### General Security
- [ ] HTTPS enabled on all domains
- [ ] Passwords changed from defaults
- [ ] No test/demo credentials in production
- [ ] Backups configured
- [ ] Logs monitored

---

## 📊 Monitoring Setup

### Google Cloud Monitoring
- [ ] View Cloud Run metrics
- [ ] Check logs: `gcloud logging read --tail`
- [ ] Monitor error rate
- [ ] Monitor response time
- [ ] Set up alerts (optional)

### Vercel Monitoring
- [ ] Dashboard → Deployments
- [ ] Check build logs
- [ ] Monitor analytics
- [ ] Set up error tracking (optional)

### Database Monitoring
- [ ] Cloud SQL dashboard
- [ ] Monitor storage usage
- [ ] Check connections
- [ ] Monitor queries

---

## 🔄 Post-Deployment

### Immediate After Deploy
- [ ] All team members can access
- [ ] Document any issues found
- [ ] Get user feedback
- [ ] Monitor for errors (24 hours)

### First Week
- [ ] Monitor performance
- [ ] Check for errors in logs
- [ ] Verify backups working
- [ ] Review costs

### Ongoing
- [ ] Regular backups
- [ ] Monitor logs weekly
- [ ] Update code as needed
- [ ] Keep dependencies current

---

## 📝 Important URLs

| Item | URL | Note |
|------|-----|------|
| Frontend | https://yourdomain.vercel.app | User access |
| Backend API | https://YOUR-CLOUD-RUN-URL | Vercel calls this |
| Dashboard | https://console.cloud.google.com | Manage backend |
| Vercel | https://vercel.com/dashboard | Manage frontend |
| Logs | Google Cloud Console | Debug issues |

---

## 💾 Backup Checklist

- [ ] Database backed up before deploy
- [ ] Cloud SQL automated backups enabled
- [ ] Test restore procedure
- [ ] Store backup locations documented
- [ ] Document recovery procedure

---

## ✅ Sign-Off

- [ ] All items above completed
- [ ] Tested by team member
- [ ] Approved for production
- [ ] Documented any issues
- [ ] Shared documentation with team

**Date Deployed:** _______________
**Deployed By:** _______________
**Approved By:** _______________

---

## 🆘 If Something Goes Wrong

1. Check [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md)
2. Review logs (Google Cloud / Vercel)
3. Test API manually: `curl https://YOUR-URL/db_status.php`
4. Check browser console for errors
5. Verify environment variables set
6. Rollback if necessary (both support it)

---

## 🎉 Success!

If all items checked, your QLBA is live in production! 🚀

**Celebrate! You made it!** 🎊
