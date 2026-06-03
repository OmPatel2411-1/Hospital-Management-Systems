import pandas as pd
import matplotlib.pyplot as plt
import os
import sys
from sqlalchemy import create_engine

# ✅ DB (YOUR DB NAME)
DB_URL = "mysql+pymysql://root:@localhost/newmedicalportal"

def die(msg: str, code: int = 1):
    print(msg)
    sys.exit(code)

def main():
    # ✅ Now supports:
    # python generate_graphs.py <patient_id> [graphs_output_folder]
    if len(sys.argv) < 2:
        die("Usage: python generate_graphs.py <patient_id> [graphs_output_folder]")

    # patient_id
    try:
        patient_id = int(sys.argv[1])
    except:
        die("Invalid patient_id argument")

    # ✅ graphs output directory (optional)
    if len(sys.argv) >= 3 and sys.argv[2].strip() != "":
        graphs_dir = sys.argv[2]
    else:
        graphs_dir = os.path.join(os.path.dirname(__file__), "graphs")

    # Ensure graphs dir exists
    os.makedirs(graphs_dir, exist_ok=True)

    # DB connect
    try:
        engine = create_engine(DB_URL)
        conn = engine.connect()
    except Exception as e:
        die(f"Database connection failed: {e}")

    # check patient exists
    try:
        df_patient = pd.read_sql(
            "SELECT id, user_id FROM patients WHERE id = %s",
            conn,
            params=(patient_id,)
        )
    except Exception as e:
        conn.close()
        die(f"Query failed (patients): {e}")

    if df_patient.empty:
        conn.close()
        die(f"Patient with ID {patient_id} does not exist")

    patient_user_id = int(df_patient.iloc[0]["user_id"])

    # 1) Blood Pressure
    try:
        df = pd.read_sql("""
            SELECT date, blood_pressure
            FROM vitals
            WHERE user_id = %s
            ORDER BY date
            LIMIT 50
        """, conn, params=(patient_user_id,))
    except Exception as e:
        conn.close()
        die(f"Query failed (blood_pressure): {e}")

    if not df.empty:
        def safe_systolic(x):
            try:
                return int(str(x).split('/')[0])
            except:
                return None

        df["systolic_bp"] = df["blood_pressure"].apply(safe_systolic)
        df = df.dropna(subset=["systolic_bp"])
        if not df.empty:
            plt.figure(figsize=(10, 5))
            plt.plot(df["date"], df["systolic_bp"], marker="o")
            plt.title("Blood Pressure Trends (Systolic)")
            plt.xlabel("Date")
            plt.ylabel("Systolic BP (mmHg)")
            plt.xticks(rotation=45)
            plt.tight_layout()
            plt.savefig(os.path.join(graphs_dir, f"blood_pressure_{patient_id}.png"))
            plt.close()

    # 2) Sugar
    try:
        df = pd.read_sql("""
            SELECT date, sugar_level
            FROM vitals
            WHERE user_id = %s
            ORDER BY date
            LIMIT 50
        """, conn, params=(patient_user_id,))
    except Exception as e:
        conn.close()
        die(f"Query failed (sugar_level): {e}")

    if not df.empty:
        plt.figure(figsize=(10, 5))
        plt.plot(df["date"], df["sugar_level"], marker="o")
        plt.title("Sugar Level Trends")
        plt.xlabel("Date")
        plt.ylabel("Sugar Level (mg/dL)")
        plt.xticks(rotation=45)
        plt.tight_layout()
        plt.savefig(os.path.join(graphs_dir, f"sugar_level_{patient_id}.png"))
        plt.close()

    # 3) Weight
    try:
        df = pd.read_sql("""
            SELECT date, weight
            FROM vitals
            WHERE user_id = %s
            ORDER BY date
            LIMIT 50
        """, conn, params=(patient_user_id,))
    except Exception as e:
        conn.close()
        die(f"Query failed (weight): {e}")

    if not df.empty:
        plt.figure(figsize=(10, 5))
        plt.bar(df["date"].astype(str), df["weight"])
        plt.title("Weight Trends")
        plt.xlabel("Date")
        plt.ylabel("Weight (kg)")
        plt.xticks(rotation=45)
        plt.tight_layout()
        plt.savefig(os.path.join(graphs_dir, f"weight_{patient_id}.png"))
        plt.close()

    # 4) Heart Rate
    try:
        df = pd.read_sql("""
            SELECT date, heart_rate
            FROM vitals
            WHERE user_id = %s
            ORDER BY date
            LIMIT 50
        """, conn, params=(patient_user_id,))
    except Exception as e:
        conn.close()
        die(f"Query failed (heart_rate): {e}")

    if not df.empty:
        plt.figure(figsize=(10, 5))
        plt.bar(df["date"].astype(str), df["heart_rate"])
        plt.title("Heart Rate Trends")
        plt.xlabel("Date")
        plt.ylabel("Heart Rate (bpm)")
        plt.xticks(rotation=45)
        plt.tight_layout()
        plt.savefig(os.path.join(graphs_dir, f"heart_rate_{patient_id}.png"))
        plt.close()

    conn.close()
    print("OK")  # for PHP debug

if __name__ == "__main__":
    main()
