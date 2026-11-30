export const isOffice=user=>['superadmin','office_staff'].includes(user.role);
export const isSuperadmin=user=>user.role==='superadmin';
export const roleLabel=role=>({superadmin:'Superadmin',technician:'Technician',office_staff:'Office Staff'})[role]||role;
