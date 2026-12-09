# ⚡ QLBA Quick Start - 5 Steps to Production

Deploy QLBA to production in just 1 hour!

## 📊 Architecture

```
Frontend (Vercel)               Backend (Google Cloud)
yourdomain.vercel.app    →      api.yourdomain.com
```

---

## 🚀 5-Step Deployment (60 minutes)

### Step 1️⃣: Organize Files (5 min)

**Windows:**
```powershell
cd c:\xampp\htdocs\QLBA
.\setup-deploy-structure.ps1
```

**Mac/Linux:**
```bash
cd QLBA
bash setup-deploy-structure.sh
```

✅ **Result:** Creates `backend/` and `frontend/` folders

---

### Step 2️⃣: Setup Backend - Google Cloud (20 min)

#### A. Install Google Cloud CLI
Download: https://cloud.google.com/sdk/docs/install

#### B. Login & Configure
```bash
gcloud auth login
gcloud config set project YOUR-PROJECT-ID
```

#### C. Create Cloud SQL Instance
1. Go to Google Cloud Console
2. Create MySQL 8.0 instance
3. Create database: `meal_db`
4. Note instance IP address

#### D. Deploy Backend
```bash
cd backend

# Edit .env.production with your values:
#   DB_HOST = instance IP
#   DB_PASS = your password
#   API_BASE_URL = https://api.yourdomain.com

# Deploy
gcloud run deploy meal-system-api \
  --source . \
  --platform managed \
  --region us-central1 \
  --allow-unauthenticated
```

✅ **Result:** Note the Cloud Run URL: `https://meal-system-api-xxxxx.run.app`

---

### Step 3️⃣: Setup Frontend - Vercel (10 min)

#### A. Go to Vercel
Visit: https://vercel.com

#### B. Import Project
1. Click "Import Project"
2. Connect GitHub (or upload `frontend/` folder)
3. Select `frontend/` as root directory

#### C. Set Environment Variables
In Vercel Dashboard → Settings → Environment Variables:

```
Name: VITE_API_URL
Value: https://meal-system-api-xxxxx.run.app
Environment: Production
```

#### D. Deploy
Click "Deploy" button

✅ **Result:** Note the Vercel URL: `https://yourdomain.vercel.app`

---

### Step 4️⃣: Test Everything (10 min)

#### Test Backend
```bash
curl https://YOUR-CLOUD-RUN-URL/db_status.php

# Should return:
# {"status":"success","message":"Database connected"}
```

#### Test Frontend
1. Open Vercel URL in browser
2. Open DevTools (F12)
3. In Console:
```javascript
console.log(AppConfig.apiUrl)  // Should show Cloud Run URL
await apiCall('db_status.php')  // Should return success
```

#### Test Full Workflow
- Login with credentials
- Load dashboard
- Create/edit menu
- Check API calls work

✅ **Result:** Everything working!

---

### Step 5️⃣: Setup Custom Domain (Optional, 5 min)

#### Option A: Vercel Domain
1. Vercel Dashboard → Settings → Domains
2. Add: `yourdomain.com`
3. Copy DNS records to your domain registrar
4. Update `VITE_API_URL` to `https://api.yourdomain.com`

#### Option B: Just use Vercel URL
Skip this step and use generated Vercel URL

✅ **Result:** Your domain points to Vercel

---

## ✅ Verification Checklist

- [ ] Backend deployed to Cloud Run
- [ ] Frontend deployed to Vercel
- [ ] Environment variables set
- [ ] Can login to frontend
- [ ] API calls work
- [ ] No console errors
- [ ] All features functional

---

## 🆘 Common Issues

### "API 404 Error"
```
Check: https://YOUR-CLOUD-RUN-URL/db_status.php exists
Check: VITE_API_URL correct in Vercel
```

### "Database Connection Error"
```
Check: Cloud SQL instance running
Check: DB credentials in .env.production correct
Check: Instance IP/connection string correct
```

### "CORS Error in Browser"
```
Check: Cloud Run allows-unauthenticated flag set
Check: CORS headers in backend/public/index.php
```

---

## 📞 Quick Commands

```bash
# View backend logs
gcloud logging read --tail

# View Vercel logs
# Go to Vercel Dashboard → Deployments → Logs

# Test API endpoint
curl -v https://your-cloud-run-url/db_status.php

# Check if database connected
gcloud sql connect meal-db-instance --user=root
```

---

## 📚 Next Steps

- Read [02-FRONTEND_SETUP.md](02-FRONTEND_SETUP.md) for detailed Vercel config
- Read [03-BACKEND_SETUP.md](03-BACKEND_SETUP.md) for detailed Google Cloud setup
- Read [04-DEPLOYMENT_CHECKLIST.md](04-DEPLOYMENT_CHECKLIST.md) for full verification
- Check [05-TROUBLESHOOTING.md](05-TROUBLESHOOTING.md) if issues arise

---

## 🎉 You're Live!

Congratulations! Your QLBA system is now in production! 🚀

**Estimated Time: 60 minutes**
**Cost: Free tier covers most deployments**
