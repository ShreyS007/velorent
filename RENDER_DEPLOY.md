# Deploying VeloRent on Render (with Supabase PostgreSQL)

Your VeloRent PHP + Supabase PostgreSQL codebase is ready to deploy on **Render** using the included `Dockerfile` and `render.yaml`.

## Steps to Deploy on Render
1. **Extract `VeloRent`** from `D:\Vehical rental system.zip` and push the `VeloRent` folder contents to a **GitHub** (or GitLab) repository.
   *(Make sure `Dockerfile` and `render.yaml` are at the root of that repository.)*
2. Go to **[dashboard.render.com](https://dashboard.render.com/)** and sign in.
3. Click **New + → Blueprint** (or **New + → Web Service**):
   - Select your GitHub repository.
   - Render automatically detects `render.yaml` / `Dockerfile` (`Docker` runtime, `Free` plan).
4. Set the **Environment Variables**:
   - Confirm **`VELORENT_DB_HOST`** matches your Supabase **Session pooler** host (`Supabase Dashboard → VehicleRentalSystem → Connect → Session pooler`, e.g. `aws-0-ap-south-1.pooler.supabase.com`).
   - Enter **`VELORENT_DB_PASS`** = your Supabase Database Password (`Supabase Dashboard → Project Settings → Database`).
   - All other `VELORENT_DB_*` variables (`VELORENT_DB_PORT=5432`, `VELORENT_DB_NAME=postgres`, `VELORENT_DB_USER=postgres.qwesbgfnpahqhoutpmbr`, `VELORENT_DB_SCHEMA=velorent`, `VELORENT_DB_SSLMODE=require`) are pre-configured in `render.yaml`.
5. Click **Deploy** — once the build finishes, Render will give you your live `https://<service-name>.onrender.com` URL!
